<?php

declare(strict_types=1);

namespace Filagora\Forums\Search;

use Filagora\Forums\Enums\ContentModerationStatus;
use Filagora\Forums\Exceptions\SearchTooBroad;
use Filagora\Forums\Models\Forum;
use Filagora\Forums\Models\Post;
use Filagora\Forums\Models\Thread;
use Filagora\Forums\Services\ForumAccess;
use Filagora\Forums\Support\ForumViewerScope;
use Filagora\Forums\Support\Models;
use Filagora\Search\Contracts\Filter;
use Filagora\Search\Enums\SortDirection;
use Filagora\Search\Filters\All;
use Filagora\Search\Filters\Any;
use Filagora\Search\Filters\Equals;
use Filagora\Search\Filters\In;
use Filagora\Search\Filters\Range;
use Filagora\Search\Search;
use Filagora\Search\Support\SearchQuery;
use Filagora\Search\Support\Sort;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The forum search. `threads()` finds threads the viewer may see: visibility becomes a filter
 * built from the viewer's `ForumViewerScope` (so no engine re-implements it), the engine returns
 * ids, and the rows are loaded and re-checked, because an index is only as fresh as its last sync.
 * `unapproved()`, `posts()` (inside one thread) and `postsAcross()` (every post that matches, newest
 * first) are database queries by nature.
 */
class ForumSearch
{
    public const PER_PAGE = 20;

    private const UNAPPROVED_LIMIT = 20;

    /** How many of the most recently active matching unapproved threads get text-searched. */
    private const UNAPPROVED_CANDIDATE_LIMIT = 2000;

    public function __construct(private readonly Search $search, private readonly ForumAccess $access) {}

    /**
     * @return LengthAwarePaginator<int, Thread>
     */
    public function threads(ForumSearchCriteria $criteria, ?Authenticatable $viewer, int $page = 1): LengthAwarePaginator
    {
        $scope = $this->access->forumScopeFor($viewer);
        $viewerId = $viewer?->getAuthIdentifier();

        if (! $this->canSeeAnything($scope, $viewerId)) {
            return new LengthAwarePaginator([], 0, self::PER_PAGE, $page);
        }

        $result = $this->search->search(ThreadSearchIndex::NAME, new SearchQuery(
            text: $criteria->query,
            filter: $this->filter($criteria, $scope, $viewerId),
            sort: $this->sort($criteria),
            page: max(1, $page),
            perPage: self::PER_PAGE,
            matching: $criteria->matching,
        ));

        $rows = Models::class('thread')::query()
            ->with(['forum', 'author', 'lastPostAuthor'])
            ->whereIn('id', $result->ids() ?: [0])
            ->get()
            ->keyBy(fn (Model $thread): string => (string) $thread->getKey());

        $threads = collect($result->ids())
            ->map(fn (int|string $id): ?Model => $rows->get((string) $id))
            ->filter(fn (?Thread $thread): bool => $thread instanceof Thread && $this->stillVisible($thread, $scope, $viewerId))
            ->values();

        // withQueryString(): the links to the other pages are the same search, not a bare `?page=2`.
        return (new LengthAwarePaginator($threads, $result->total, self::PER_PAGE, $page, ['path' => LengthAwarePaginator::resolveCurrentPath()]))->withQueryString();
    }

    /**
     * Pending and rejected threads matching the search, for staff who asked to include them. The
     * index holds only approved threads, so these always come from the database.
     *
     * @return Collection<int, Thread>
     */
    public function unapproved(ForumSearchCriteria $criteria): Collection
    {
        $query = Models::class('thread')::query()
            ->with('forum')
            ->whereIn('moderation_status', [ContentModerationStatus::PENDING->value, ContentModerationStatus::REJECTED->value, ContentModerationStatus::REJECTED_FINAL->value])
            ->whereHas('forum', fn (Builder $forum) => $forum->where('is_active', true));

        if ($criteria->forumId !== null) {
            $query->where('forum_id', $criteria->forumId);
        }

        if ($criteria->authorId !== null) {
            $query->where('author_id', $criteria->authorId);
        }

        if ($criteria->minReplies > 0) {
            $query->where('reply_count', '>=', $criteria->minReplies);
        }

        if ($criteria->sinceTimestamp() !== null) {
            $query->where('last_activity_at', '>=', date('Y-m-d H:i:s', $criteria->sinceTimestamp()));
        }

        if ($criteria->query !== '') {
            // Rejected threads are never pruned, so the text match only runs over the most
            // recently active threads that pass the other filters.
            $key = $query->getModel()->getQualifiedKeyName();
            $recent = (clone $query)->reorder()->orderByDesc('last_activity_at')->limit(self::UNAPPROVED_CANDIDATE_LIMIT)->pluck($key);
            $like = $this->like($criteria->query);
            $query->whereIn($key, $recent->all() ?: [0])
                ->where(fn (Builder $match) => $match
                    ->where('title', 'like', $like)
                    ->orWhereHas('posts', fn (Builder $post) => $post->where('body', 'like', $like)));
        }

        /** @var Collection<int, Thread> $found */
        $found = $query->orderByDesc('last_activity_at')->orderByDesc('id')->limit(self::UNAPPROVED_LIMIT)->get();

        return $found;
    }

    /**
     * Posts in one thread that match. `$visiblePosts` is the viewer's own post set for the thread
     * page, so the post numbers and page numbers computed here line up with what they see there.
     *
     * @param  Builder<Post>  $visiblePosts
     * @return LengthAwarePaginator<int, Post>
     */
    public function posts(Builder $visiblePosts, ForumSearchCriteria $criteria, bool $approvedOnly, int $page = 1, int $postsPerPage = 20): LengthAwarePaginator
    {
        $model = $visiblePosts->getModel();
        $col = static fn (string $column): string => $model->qualifyColumn($column);
        $newest = $criteria->postSort === 'newest';
        $order = $newest ? 'desc' : 'asc';

        $matches = (clone $visiblePosts)
            ->with('author')
            ->when($approvedOnly, fn (Builder $query) => $query
                ->where($col('is_deleted'), false)
                ->where($col('moderation_status'), ContentModerationStatus::APPROVED->value))
            ->when($criteria->query !== '', fn (Builder $query) => $query->where($col('body'), 'like', $this->like($criteria->query)))
            ->when($criteria->authorId !== null, fn (Builder $query) => $query->where($col('author_id'), $criteria->authorId))
            ->when($criteria->mineUserId !== null, fn (Builder $query) => $query->where($col('author_id'), $criteria->mineUserId))
            ->when($criteria->sinceTimestamp() !== null, fn (Builder $query) => $query->where($col('created_at'), '>=', date('Y-m-d H:i:s', (int) $criteria->sinceTimestamp())))
            ->orderBy($col('created_at'), $order)
            ->orderBy($col('id'), $order)
            ->paginate(self::PER_PAGE, [$col('*')], 'page', $page)
            ->withQueryString();

        $matches->getCollection()->each(function (Post $post) use ($visiblePosts, $postsPerPage, $col): void {
            $position = (clone $visiblePosts)
                ->where(fn (Builder $query) => $query
                    ->where($col('created_at'), '<', $post->created_at)
                    ->orWhere(fn (Builder $same) => $same->where($col('created_at'), $post->created_at)->where($col('id'), '<', $post->id)))
                ->count() + 1;

            $post->setAttribute('search_post_number', $position);
            $post->setAttribute('search_page', (int) ceil($position / max(1, $postsPerPage)));
        });

        return $matches;
    }

    /**
     * Posts, not threads, that match across the forums the viewer may see (or in one forum), newest
     * first: every approved post whose text has the search words, in an active forum, in an approved
     * thread the viewer can read. The posts are not in the search engine, so this is a database
     * query: MariaDB's FULLTEXT index on the post text, or LIKE where there is none. It pages with
     * "next" and "previous" only, because counting every match of a common word is the slow part.
     * Even a page has to sort every match first, so the query runs under `search.post_time_limit`.
     *
     * @return Paginator<int, Post>
     *
     * @throws SearchTooBroad when the search runs past that limit; its message is for the user.
     */
    public function postsAcross(ForumSearchCriteria $criteria, ?Authenticatable $viewer, int $page = 1): Paginator
    {
        $scope = $this->access->forumScopeFor($viewer);
        $viewerId = $viewer?->getAuthIdentifier();

        if (! $this->canSeeAnything($scope, $viewerId)) {
            return new Paginator([], self::PER_PAGE, $page);
        }

        $postModel = Models::class('post');
        $posts = (new $postModel)->getTable();
        $threads = (new (Models::class('thread')))->getTable();
        $forums = (new (Models::class('forum')))->getTable();

        $query = $postModel::query()
            ->select("{$posts}.*")
            ->join($threads, "{$threads}.id", '=', "{$posts}.thread_id")
            ->join($forums, "{$forums}.id", '=', "{$threads}.forum_id")
            ->where("{$forums}.is_active", true)
            ->where("{$threads}.moderation_status", ContentModerationStatus::APPROVED->value)
            ->where("{$posts}.is_deleted", false)
            ->where("{$posts}.moderation_status", ContentModerationStatus::APPROVED->value);

        if (! $scope->unrestricted) {
            $query->where(function (Builder $visible) use ($scope, $viewerId, $threads): void {
                $visible->whereIn("{$threads}.forum_id", $scope->fullForumIds ?: [0]);

                if ($scope->ownThreadsForumIds !== [] && $viewerId !== null) {
                    $visible->orWhere(fn (Builder $own) => $own
                        ->whereIn("{$threads}.forum_id", $scope->ownThreadsForumIds)
                        ->where("{$threads}.author_id", $viewerId));
                }
            });
        }

        $query
            ->when($criteria->forumId !== null, fn (Builder $query) => $query->where("{$threads}.forum_id", $criteria->forumId))
            ->when($criteria->authorId !== null, fn (Builder $query) => $query->where("{$posts}.author_id", $criteria->authorId))
            ->when($criteria->mineUserId !== null, fn (Builder $query) => $query->where("{$posts}.author_id", $criteria->mineUserId))
            ->when($criteria->sinceTimestamp() !== null, fn (Builder $query) => $query->where("{$posts}.created_at", '>=', date('Y-m-d H:i:s', (int) $criteria->sinceTimestamp())))
            ->when($criteria->query !== '', function (Builder $query) use ($criteria, $posts): void {
                if (config('filagora-forums.search.fulltext', true) && in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
                    $query->whereFullText("{$posts}.body", '"'.str_replace('"', '', $criteria->query).'"', ['mode' => 'boolean']);

                    return;
                }

                $query->where("{$posts}.body", 'like', $this->like($criteria->query));
            });

        $query
            ->with(['thread.forum', 'author'])
            ->orderByDesc("{$posts}.created_at")
            ->orderByDesc("{$posts}.id");

        $limit = config('filagora-forums.search.post_time_limit');

        /** @var Paginator<int, Post> $matches */
        $matches = SearchTimeLimit::run(
            $query->getConnection(),
            is_numeric($limit) ? (float) $limit : null,
            fn (): Paginator => $query->simplePaginate(self::PER_PAGE, ["{$posts}.*"], 'page', max(1, $page)),
        )->withQueryString();

        return $matches;
    }

    private function canSeeAnything(ForumViewerScope $scope, int|string|null $viewerId): bool
    {
        return $scope->unrestricted || $scope->fullForumIds !== [] || ($scope->ownThreadsForumIds !== [] && $viewerId !== null);
    }

    private function stillVisible(Thread $thread, ForumViewerScope $scope, int|string|null $viewerId): bool
    {
        $forum = $thread->forum;

        if ($thread->moderation_status !== ContentModerationStatus::APPROVED || ! $forum instanceof Forum || ! $forum->is_active) {
            return false;
        }

        return $scope->unrestricted
            || in_array((int) $thread->forum_id, $scope->fullForumIds, true)
            || ($viewerId !== null && (string) $thread->author_id === (string) $viewerId && in_array((int) $thread->forum_id, $scope->ownThreadsForumIds, true));
    }

    private function filter(ForumSearchCriteria $criteria, ForumViewerScope $scope, int|string|null $viewerId): Filter
    {
        $filters = [new Equals('forum_is_active', true)];

        if (! $scope->unrestricted) {
            $visible = [];

            if ($scope->fullForumIds !== []) {
                $visible[] = new In('forum_id', $scope->fullForumIds);
            }

            if ($scope->ownThreadsForumIds !== [] && $viewerId !== null) {
                $visible[] = new All(new In('forum_id', $scope->ownThreadsForumIds), new Equals('author_id', (int) $viewerId));
            }

            $filters[] = new Any(...$visible);
        }

        if ($criteria->forumId !== null) {
            $filters[] = new Equals('forum_id', (int) $criteria->forumId);
        }

        if ($criteria->authorId !== null) {
            $filters[] = $criteria->authorMode === 'posted'
                ? new In('post_author_ids', [(int) $criteria->authorId])
                : new Equals('author_id', (int) $criteria->authorId);
        }

        if ($criteria->mineUserId !== null) {
            $filters[] = new In('post_author_ids', [(int) $criteria->mineUserId]);
        }

        if ($criteria->minReplies > 0) {
            $filters[] = new Range('reply_count', gte: $criteria->minReplies);
        }

        if ($criteria->sinceTimestamp() !== null) {
            $filters[] = new Range('last_post_at_ts', gte: $criteria->sinceTimestamp());
        }

        return new All(...$filters);
    }

    /**
     * @return list<Sort>
     */
    private function sort(ForumSearchCriteria $criteria): array
    {
        return match ($criteria->effectiveSort()) {
            'newest' => [new Sort('created_at_ts', SortDirection::DESC)],
            'replies' => [new Sort('reply_count', SortDirection::DESC)],
            'relevance' => [],
            default => [new Sort('last_post_at_ts', SortDirection::DESC)],
        };
    }

    private function like(string $text): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text).'%';
    }
}
