<?php

namespace App\Livewire;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * Panel duyurusu: her kullanıcıya, kapatana kadar gösterilir; kapatınca bir daha çıkmaz.
 * Yeni bir duyuru için KEY ve PUBLISHED_AT değiştirilip metinler güncellenir.
 */
class PanelAnnouncement extends Component
{
    public const KEY = 'panel-yenilendi-2026-12';

    /**
     * Bu tarihten sonra açılan hesaplar eski paneli görmediği için duyuruyu da görmez.
     */
    public const PUBLISHED_AT = '2026-12-31';

    public bool $isVisible = false;

    public function mount(): void
    {
        $this->isVisible = static::isUnreadBy(auth()->user());
    }

    public function dismiss(): void
    {
        abort_unless(auth()->check(), 403);

        DB::table('announcement_reads')->insertOrIgnore([
            'user_id' => auth()->id(),
            'announcement' => static::KEY,
            'read_at' => now(),
        ]);

        $this->isVisible = false;
    }

    /**
     * Duyuru yüzünden panel hiçbir durumda açılmaz hale gelmesin diye hata olursa gösterilmez.
     */
    public static function isUnreadBy(?User $user): bool
    {
        if ($user === null || $user->created_at?->gte(static::PUBLISHED_AT)) {
            return false;
        }

        return rescue(fn (): bool => DB::table('announcement_reads')
            ->where('user_id', $user->getKey())
            ->where('announcement', static::KEY)
            ->doesntExist(), false);
    }

    public function render(): View
    {
        return view('livewire.panel-announcement');
    }
}
