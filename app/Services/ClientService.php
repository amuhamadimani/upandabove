<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Media;

/** The client logos in the "Seen & Trusted" marquee. */
class ClientService
{
    public function __construct(private ChangeLog $log, private Ordering $ordering, private MediaService $media) {}

    public function add(string $name, string $logo, string $me): void
    {
        $name = $this->name($name);
        $logo = $this->logo($logo);
        $id = Cms::nextId(Client::pluck('id'), 'C', 3);
        Client::create(['id' => $id, 'name' => $name, 'logo' => $logo, 'sort' => (int) Client::max('sort') + 1, 'updated_by' => $me]);
        $this->log->record($me, 'Clients', $id, $name, 'Created', 'Logo added to the marquee');
    }

    public function rename(string $id, string $name, string $me): void
    {
        $client = $this->find($id);
        $name = $this->name($name);
        if ($name === $client->name) {
            return;
        }
        $old = $client->name;
        $client->update(['name' => $name, 'updated_by' => $me]);
        $this->log->record($me, 'Clients', $id, $name, 'Edited', "Renamed from \"$old\"");
    }

    /** A new file for a logo that keeps its name and place. The old upload is removed afterwards. */
    public function replace(string $id, string $logo, string $me): void
    {
        $client = $this->find($id);
        $logo = $this->logo($logo);
        if ($logo === $client->logo) {
            return;
        }
        $client->update(['logo' => $logo, 'updated_by' => $me]);
        $this->log->record($me, 'Clients', $id, $client->name, 'Edited', 'Logo file replaced');
    }

    public function move(string $id, string $direction, string $me): void
    {
        $client = $this->ordering->move(Client::class, $id, $direction);
        $this->log->record($me, 'Clients', 'order:clients', 'Logo order', 'Edited', "$client->name moved ".($direction === 'up' ? 'up' : 'down'));
    }

    public function delete(string $id, string $me): void
    {
        $client = $this->find($id);
        $client->delete();
        $this->ordering->renumber(Client::class);
        $this->log->record($me, 'Clients', $id, $client->name, 'Deleted', 'Logo removed from the marquee');
    }

    private function find(string $id): Client
    {
        return Client::find($id) ?? throw new CmsException('This logo no longer exists.');
    }

    private function logo(string $logo): string
    {
        $logo = Cms::clean($logo);
        if ($logo === '') {
            throw new CmsException('Upload the logo file first.');
        }
        if (! Cms::isImage($logo)) {
            throw new CmsException('The logo is not recognised. Upload it again.');
        }
        $this->media->requireStored([$logo]);
        if (Media::where('id', $logo)->where('mime', 'like', 'video/%')->exists()) {
            throw new CmsException('A logo has to be a picture.');
        }

        return $logo;
    }

    private function name(string $name): string
    {
        return Cms::clean($name) ?: throw new CmsException('A logo needs a client name.');
    }
}
