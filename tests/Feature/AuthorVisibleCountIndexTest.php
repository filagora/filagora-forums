<?php

declare(strict_types=1);

use Filagora\Core\Support\Tables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Counting a member's visible posts joins each post to its thread, so the author index carries
 * thread_id: the count then reads the index alone instead of every one of the member's post rows.
 */

function authorIndexMigration(): object
{
    return require __DIR__.'/../../database/migrations/2026_12_28_000000_add_thread_id_to_posts_author_visible_count_index.php';
}

/**
 * @return list<string>|null
 */
function authorIndexColumns(): ?array
{
    return collect(Schema::getIndexes(Tables::name('posts')))->firstWhere('name', 'posts_author_visible_count_idx')['columns'] ?? null;
}

afterEach(function () {
    authorIndexMigration()->up();
});

it('widens the author index with thread_id in one online statement, and narrows it back', function () {
    authorIndexMigration()->down();
    expect(authorIndexColumns())->toBe(['author_id', 'is_deleted', 'moderation_status']);

    DB::enableQueryLog();
    authorIndexMigration()->up();
    $statements = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_starts_with($sql, 'alter table'))->values();

    expect(authorIndexColumns())->toBe(['author_id', 'is_deleted', 'moderation_status', 'thread_id'])
        ->and($statements)->toHaveCount(1)
        ->and($statements[0])->toContain('drop index')->toContain('add index')->toContain('lock=none');
});

it('leaves an index already widened by hand alone', function () {
    expect(authorIndexColumns())->toBe(['author_id', 'is_deleted', 'moderation_status', 'thread_id']);

    DB::enableQueryLog();
    authorIndexMigration()->up();

    expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_starts_with($sql, 'alter table')))->toBeEmpty()
        ->and(authorIndexColumns())->toBe(['author_id', 'is_deleted', 'moderation_status', 'thread_id']);
});

it('counts a member\'s visible posts from the index alone', function () {
    $plan = DB::selectOne(sprintf(
        'explain select count(*) from %1$s force index (posts_author_visible_count_idx) where author_id = 1 and is_deleted = 0 and moderation_status = ? and thread_id > 0',
        Tables::name('posts'),
    ), ['approved']);

    expect($plan->key)->toBe('posts_author_visible_count_idx')
        ->and($plan->Extra)->toContain('Using index');
});
