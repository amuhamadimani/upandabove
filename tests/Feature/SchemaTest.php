<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public static function tables(): array
    {
        return [
            ['users', ['id', 'username', 'password', 'created_at', 'updated_at']],
            ['works', ['id', 'title', 'slug', 'client', 'year', 'info', 'result', 'link_url', 'link_label', 'cover', 'featured', 'status', 'sort', 'updated_by', 'created_at', 'updated_at']],
            ['scopes', ['id', 'name', 'status', 'sort']],
            ['work_scope', ['work_id', 'scope_id', 'sort']],
            ['gallery_images', ['id', 'work_id', 'image', 'width', 'sort']],
            ['clients', ['id', 'name', 'logo', 'sort', 'updated_by', 'created_at', 'updated_at']],
            ['media', ['id', 'kind', 'mime', 'original_name', 'bytes', 'width', 'height', 'duration', 'path', 'created_at']],
            ['changes', ['id', 'time', 'by', 'area', 'item_id', 'item', 'action', 'detail']],
            ['publishes', ['id', 'time', 'by', 'summary', 'result', 'commit', 'snapshot']],
        ];
    }

    #[DataProvider('tables')]
    public function test_table_has_its_columns(string $table, array $columns): void
    {
        $this->assertEqualsCanonicalizing($columns, Schema::getColumnListing($table));
    }

    public static function uniqueKeys(): array
    {
        return [
            ['users', ['username']],
            ['works', ['slug']],
            ['scopes', ['name']],
            ['work_scope', ['work_id', 'scope_id']],
        ];
    }

    #[DataProvider('uniqueKeys')]
    public function test_table_keeps_values_unique(string $table, array $columns): void
    {
        $unique = collect(Schema::getIndexes($table))->where('unique', true)->pluck('columns')->all();

        $this->assertContains($columns, $unique);
    }
}
