<?php

declare(strict_types=1);

namespace Tests\Unit\Website;

use Ibiz\Modules\Website\Support\WebsiteListQuery;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * The shared public/management list contract: bounded pagination, allowlisted
 * sort, and escaped search.
 */
class WebsiteListQueryTest extends TestCase
{
    public function test_per_page_is_bounded_and_defaulted(): void
    {
        $this->assertSame(15, WebsiteListQuery::perPage($this->request([])));
        $this->assertSame(50, WebsiteListQuery::perPage($this->request(['per_page' => 50])));
        $this->assertSame(100, WebsiteListQuery::perPage($this->request(['per_page' => 5000])));
        $this->assertSame(15, WebsiteListQuery::perPage($this->request(['per_page' => 0])));
        $this->assertSame(10, WebsiteListQuery::perPage($this->request(['per_page' => -3]), 10));
    }

    public function test_sort_by_falls_back_to_the_default_when_not_allowlisted(): void
    {
        $allowed = ['title', 'published_at', 'id'];

        $this->assertSame('title', WebsiteListQuery::sortBy($this->request(['sort_by' => 'title']), $allowed, 'id'));
        $this->assertSame('id', WebsiteListQuery::sortBy($this->request(['sort_by' => 'title; drop table']), $allowed, 'id'));
        $this->assertSame('id', WebsiteListQuery::sortBy($this->request([]), $allowed, 'id'));
        $this->assertSame('title', WebsiteListQuery::sortBy($this->request([]), $allowed, 'not-allowed'));
        $this->assertSame('id', WebsiteListQuery::sortBy($this->request([]), [], 'id'));
    }

    public function test_sort_direction_only_allows_asc_or_desc(): void
    {
        $this->assertSame('asc', WebsiteListQuery::sortDirection($this->request(['sort_dir' => 'asc']), 'desc'));
        $this->assertSame('desc', WebsiteListQuery::sortDirection($this->request(['sort_dir' => 'DESC']), 'asc'));
        $this->assertSame('desc', WebsiteListQuery::sortDirection($this->request(['sort_dir' => 'sideways']), 'desc'));
        $this->assertSame('desc', WebsiteListQuery::sortDirection($this->request([]), 'desc'));
    }

    public function test_search_is_trimmed_length_limited_and_null_when_empty(): void
    {
        $this->assertNull(WebsiteListQuery::search($this->request([])));
        $this->assertNull(WebsiteListQuery::search($this->request(['search' => '   '])));
        $this->assertSame('hello', WebsiteListQuery::search($this->request(['search' => '  hello  '])));
        $this->assertSame(100, mb_strlen((string) WebsiteListQuery::search($this->request(['search' => str_repeat('a', 300)]))));
    }

    public function test_escape_like_neutralizes_wildcards(): void
    {
        $this->assertSame('100\% off', WebsiteListQuery::escapeLike('100% off'));
        $this->assertSame('a\_b', WebsiteListQuery::escapeLike('a_b'));
        $this->assertSame('c\\\\d', WebsiteListQuery::escapeLike('c\\d'));
    }

    public function test_boolean_filter_parses_common_representations(): void
    {
        $this->assertTrue(WebsiteListQuery::boolean($this->request(['featured' => 'true']), 'featured'));
        $this->assertTrue(WebsiteListQuery::boolean($this->request(['featured' => 1]), 'featured'));
        $this->assertFalse(WebsiteListQuery::boolean($this->request(['featured' => '0']), 'featured'));
        $this->assertFalse(WebsiteListQuery::boolean($this->request(['featured' => 'off']), 'featured'));
        $this->assertNull(WebsiteListQuery::boolean($this->request([]), 'featured'));
        $this->assertNull(WebsiteListQuery::boolean($this->request(['featured' => 'maybe']), 'featured'));
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function request(array $query): Request
    {
        return Request::create('/', 'GET', $query);
    }
}
