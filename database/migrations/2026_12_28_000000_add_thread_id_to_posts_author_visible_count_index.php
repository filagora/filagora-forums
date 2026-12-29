<?php

declare(strict_types=1);

use Filagora\Core\Support\Tables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A member's visible posts are counted by joining each post to its thread, to keep out threads and
 * forums the viewer may not see. Without thread_id in this index the database reads every one of
 * the member's post rows for it: about six seconds for a member with 60,000 posts on a table larger
 * than the buffer pool. With it the count reads only the index, in a fifth of a second.
 *
 * Guarded, because a site may already have widened the index by hand. On MariaDB and MySQL the drop
 * and the add are one online ALTER, so the table is never without the index and never locked.
 */
return new class extends Migration
{
    private const INDEX = 'posts_author_visible_count_idx';

    private const WIDENED = ['author_id', 'is_deleted', 'moderation_status', 'thread_id'];

    private const NARROW = ['author_id', 'is_deleted', 'moderation_status'];

    public function up(): void
    {
        $this->reshape(self::WIDENED);
    }

    public function down(): void
    {
        $this->reshape(self::NARROW);
    }

    /**
     * @param  list<string>  $columns
     */
    private function reshape(array $columns): void
    {
        $table = Tables::name('posts');
        $current = collect(Schema::getIndexes($table))->firstWhere('name', self::INDEX);

        if ($current !== null && $current['columns'] === $columns) {
            return;
        }

        if ($current !== null && in_array(DB::getDriverName(), ['mariadb', 'mysql'], true)) {
            $grammar = DB::getQueryGrammar();
            $index = $grammar->wrap(self::INDEX);

            DB::statement(sprintf(
                'alter table %s drop index %s, add index %s (%s), algorithm=inplace, lock=none',
                $grammar->wrapTable($table),
                $index,
                $index,
                $grammar->columnize($columns),
            ));

            return;
        }

        Schema::table($table, function (Blueprint $blueprint) use ($current, $columns): void {
            if ($current !== null) {
                $blueprint->dropIndex(self::INDEX);
            }

            $blueprint->index($columns, self::INDEX);
        });
    }
};
