<?php

namespace Tests\Feature;

use App\Models\Change;
use App\Models\Client;
use App\Models\Media;
use Illuminate\Support\Facades\Storage;

class ReplaceLogoTest extends CmsTestCase
{
    private function logo(): string
    {
        return $this->upload('client', 'logo.svg', 'image/svg+xml', base64_encode(self::SVG));
    }

    public function test_a_logo_file_is_swapped_in_place_and_the_old_file_goes(): void
    {
        $first = $this->logo();
        $this->ok('addClient', 'Acme', $first);
        $client = Client::where('name', 'Acme')->firstOrFail();
        $second = $this->logo();

        $data = $this->ok('replaceClientLogo', $client->id, $second)['data'];

        $now = collect($data['clients'])->firstWhere('id', $client->id);
        $this->assertSame([$second, 'Acme', $client->sort], [$now['logo'], $now['name'], $now['order']]);
        $this->assertNull(Media::find($first));
        Storage::disk('media')->assertMissing("$first.svg");
        Storage::disk('media')->assertExists("$second.svg");
        $this->assertSame('Logo file replaced', Change::latest('id')->first()->detail);
    }

    public function test_only_a_stored_logo_can_take_its_place(): void
    {
        $client = Client::firstOrFail();

        $this->refused('/Upload the logo file first/', 'replaceClientLogo', $client->id, '');
        $this->refused('/not recognised/', 'replaceClientLogo', $client->id, '../../.env');
        $this->refused('/no longer stored/', 'replaceClientLogo', $client->id, '0123456789abcdef');
        $this->refused('/no longer exists/', 'replaceClientLogo', 'C999', $this->logo());
        $this->assertSame($client->logo, $client->fresh()->logo);
    }
}
