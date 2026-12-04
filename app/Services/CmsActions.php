<?php

namespace App\Services;

/** The only things the screens may ask for. Anything else is refused. */
class CmsActions
{
    /* The calls that can stop a work or logo from using a picture. After one of them, any upload
       that nothing uses any more is deleted, so pictures nobody can see don't pile up. */
    private const EDITS = ['saveWork', 'deleteWork', 'deleteClient', 'replaceClientLogo'];

    private const ACTIONS = [
        'getData', 'saveWork', 'deleteWork', 'moveWork',
        'addScope', 'renameScope', 'setScopeStatus', 'moveScope', 'deleteScope',
        'addClient', 'renameClient', 'replaceClientLogo', 'moveClient', 'deleteClient',
        'uploadImage', 'publish',
    ];

    public function __construct(
        private WriteLock $lock, private CmsData $data, private WorkService $works,
        private ScopeService $scope, private ClientService $clients, private MediaService $media,
        private PublishService $publisher,
    ) {}

    public function knows(string $action): bool
    {
        return in_array($action, self::ACTIONS, true);
    }

    public function call(string $action, array $args, string $me): array
    {
        ksort($args);
        if ($action === 'getData') {
            return $this->data->get($me);
        }
        if ($action === 'publish') {
            $this->lock->run(fn () => $this->publisher->publish($me), $this->publisher->afterPublish(...));

            return ['data' => $this->data->get($me)];
        }
        $before = [];

        return $this->lock->run(
            function () use ($action, $args, $me, &$before) {
                if (in_array($action, self::EDITS, true)) {
                    $before = $this->media->used();
                }

                return $this->change($action, array_map(fn ($a) => $a ?? '', array_pad($args, 4, '')), $me);
            },
            // Files can't be undone, so they go only after the change is saved.
            function () use (&$before) {
                if ($before) {
                    $this->media->dropUnused($before);
                }
            },
        );
    }

    private function change(string $action, array $a, string $me): array
    {
        if ($action === 'uploadImage') {
            return $this->media->upload($a[0], $a[1], $a[2], $a[3]);
        }
        $id = null;
        match ($action) {
            'saveWork' => $id = $this->works->save($a[0], $me),
            'deleteWork' => $this->works->delete($a[0], $me),
            'moveWork' => $this->works->move($a[0], $a[1], $me),
            'addScope' => $this->scope->add($a[0], $me),
            'renameScope' => $this->scope->rename($a[0], $a[1], $me),
            'setScopeStatus' => $this->scope->setStatus($a[0], $a[1], $me),
            'moveScope' => $this->scope->move($a[0], $a[1], $me),
            'deleteScope' => $this->scope->delete($a[0], $me),
            'addClient' => $this->clients->add($a[0], $a[1], $me),
            'renameClient' => $this->clients->rename($a[0], $a[1], $me),
            'replaceClientLogo' => $this->clients->replace($a[0], $a[1], $me),
            'moveClient' => $this->clients->move($a[0], $a[1], $me),
            'deleteClient' => $this->clients->delete($a[0], $me),
        };

        return ['data' => $this->data->get($me)] + ($id ? ['id' => $id] : []);
    }
}
