<?php

namespace Tests\Feature;

/**
 * The new CMS must answer with the same keys and kinds of value as the old one. The sample in
 * tests/fixtures/worker-responses.json was taken from the old Worker after one saved edit.
 */
class DataShapeTest extends CmsTestCase
{
    private function sample(): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/worker-responses.json')), true);
    }

    /** Every path in a value with the kinds found there; list items are merged. */
    private function shape(mixed $value, string $path = '', array &$out = []): array
    {
        if (is_array($value)) {
            $list = array_is_list($value);
            $out[$path][$list ? 'list' : 'object'] = true;
            foreach ($value as $key => $item) {
                $this->shape($item, $list ? "{$path}[]" : "$path.$key", $out);
            }
        } else {
            $out[$path][gettype($value)] = true;
        }

        return $out;
    }

    private function normalized(array $shape): array
    {
        ksort($shape);

        return array_map(function (array $kinds) {
            ksort($kinds);

            return implode('|', array_keys($kinds));
        }, $shape);
    }

    public function test_data_has_the_same_keys_and_kinds(): void
    {
        $work = $this->work($this->ok('getData'), 'W002');
        $saved = $this->ok('saveWork', $this->asInput($work, ['title' => 'Butter *Baby*']));

        $old = $this->normalized($this->shape($this->sample()['getData']));
        // Added since the old CMS: a work's website link and the list of videos (empty here).
        $added = ['.videos' => 'list', '.works[].link_label' => 'string', '.works[].link_url' => 'string'];
        $new = $this->normalized($this->shape($saved['data']));
        $this->assertSame($added, array_intersect_key($new, $added));
        $new = array_diff_key($new, $added);

        $this->assertSame($old, $new);
        $this->assertSame(array_keys($this->sample()['saveWork']), ['id']);
        $this->assertSame('W002', $saved['id']);
    }

    public function test_an_upload_answers_the_same_way(): void
    {
        $upload = $this->ok('uploadImage', 'work', 'a.png', 'image/png', self::PNG);

        $this->assertSame(array_keys($this->sample()['uploadImage']), array_keys($upload));
    }

    public function test_only_the_latest_thirty_changes_and_twenty_publishes_are_sent(): void
    {
        foreach (range(1, 35) as $n) {
            $this->ok('addScope', "Line $n");
        }
        foreach (range(1, 21) as $n) {
            $this->travel(1)->seconds();
            $this->ok('addScope', "More $n");
            $this->travel(1)->seconds();
            $data = $this->ok('publish')['data'];
        }

        $this->assertCount(20, $data['publishes']);
        $this->assertSame('P022', $data['publishes'][0]['id']);
        $this->assertCount(30, $data['changes']);
        $this->assertSame('More 21', $data['changes'][0]['item']);
    }
}
