<?php

namespace Tests\Feature;

/** What a work must have before it can be saved. Year, result and the website link may stay empty. */
class RequiredFieldsTest extends CmsTestCase
{
    public function test_each_required_field_is_asked_for_by_name(): void
    {
        $before = $this->ok('getData');

        foreach ([
            'Title' => ['title' => '  '],
            'Cover' => ['cover' => ''],
            'About the work' => ['info' => " \n "],
            'Scope' => ['scope' => []],
            'Client' => ['client' => ''],
            'Gallery' => ['gallery' => []],
        ] as $label => $empty) {
            $this->refused("/^Fill in the required fields: $label\\.$/", 'saveWork', $this->filled($empty));
        }

        $this->assertSame($before, $this->ok('getData'));
    }

    public function test_all_that_is_missing_is_named_at_once_for_drafts_too(): void
    {
        $this->refused('/^Fill in the required fields: Title, Cover, About the work, Scope, Client, Gallery\.$/', 'saveWork', ['status' => 'Draft']);
    }

    public function test_unknown_scope_items_and_empty_gallery_places_do_not_count(): void
    {
        $this->refused('/required fields: Scope, Gallery\./', 'saveWork', $this->filled(['scope' => ['SC99'], 'gallery' => [['image' => '']]]));
    }

    public function test_year_result_and_website_link_may_stay_empty(): void
    {
        $result = $this->ok('saveWork', $this->filled(['year' => '', 'result' => '', 'link_url' => '', 'link_label' => '']));

        $saved = $this->work($result['data'], $result['id']);
        $this->assertSame(['', '', ''], [$saved['year'], $saved['result'], $saved['link_url']]);
    }
}
