<?php

namespace App\View\Schedules;

use App\Models\Role;
use App\Models\User;
use App\Services\Media\GalleryUtils;

/**
 * What the schedule form's photo gallery starts from (Page content > Gallery in role/edit.blade.php,
 * partials/gallery-section, and the editor's island started by resources/js/pages/role-edit/gallery.js): the
 * photos, the draft token new uploads go under and the ids the page knew (GalleryUtils::editorState(), the
 * photos as the page posted them after a save the server refused), the editor's mode (edit on a paid plan,
 * downgraded where a free plan keeps photos it can no longer show, locked where it has none, readonly in the
 * demo), and what the island hands the editor. Worked out once a page: the draft token is new on every call.
 */
final class GalleryEditor
{
    /** @var array{images: array<int, array<string, mixed>>, token: string, known: string[]}|null */
    private ?array $state = null;

    private ?string $mode = null;

    public function __construct(private Role $role, private User $user) {}

    /** @return array{images: array<int, array<string, mixed>>, token: string, known: string[]} */
    public function state(): array
    {
        return $this->state ??= GalleryUtils::editorState($this->role, null, $this->user);
    }

    public function mode(): string
    {
        return $this->mode ??= is_demo_mode() ? 'readonly' : ($this->role->isPro() ? 'edit' : (count($this->state()['images']) ? 'downgraded' : 'locked'));
    }

    /** Whether the editor is started: a saved schedule (the form is drawn for no other) whose plan has a gallery. */
    public function on(): bool
    {
        return $this->role->exists && $this->mode() !== 'locked';
    }

    /** @return array<string, mixed> */
    public function setup(): array
    {
        if (! $this->on()) {
            return ['galleryOn' => false];
        }

        return [
            'galleryOn' => true,
            'uploadUrl' => route('gallery.upload', ['subdomain' => $this->role->subdomain]),
            'draftToken' => $this->state()['token'],
            'csrf' => csrf_token(),
            'max' => GalleryUtils::maxImages(),
            'maxBytes' => GalleryUtils::maxUploadBytes(),
            'initialImages' => $this->state()['images'],
            'knownIds' => $this->state()['known'],
            't' => [
                'gallery_unsaved_schedule' => __('messages.gallery_unsaved_schedule'),
                'gallery_finishing' => __('messages.gallery_finishing'),
            ],
        ];
    }
}
