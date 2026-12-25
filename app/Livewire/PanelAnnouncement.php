<?php

namespace App\Livewire;

use App\Models\Announcement;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Yayındaki duyuruyu her kullanıcıya, kapatana kadar gösterir; birden fazlaysa sırayla açılır.
 */
class PanelAnnouncement extends Component
{
    public function dismiss(int $announcementId): void
    {
        abort_unless(auth()->check(), 403);

        Announcement::query()->published()->find($announcementId)
            ?->readers()->syncWithoutDetaching([auth()->id() => ['read_at' => now()]]);
    }

    public function render(): View
    {
        return view('livewire.panel-announcement', ['announcement' => $this->nextUnread()]);
    }

    /**
     * Duyuru yüzünden panel hiçbir durumda açılmaz hale gelmesin diye hata olursa gösterilmez.
     */
    private function nextUnread(): ?Announcement
    {
        if (! auth()->check()) {
            return null;
        }

        return rescue(fn (): ?Announcement => Announcement::query()
            ->published()
            ->unreadBy(auth()->user())
            ->latest('starts_at')
            ->latest('id')
            ->first());
    }
}
