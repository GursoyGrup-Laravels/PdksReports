<?php

namespace App\Filament\Exports\Concerns;

use OpenSpout\Common\Entity\Style\Color;
use OpenSpout\Common\Entity\Style\Style;

/**
 * Excel başlık satırının görünümü. Hücre değerlerine ve sütun sırasına dokunmaz.
 */
trait HasExcelStyle
{
    public function getXlsxHeaderCellStyle(): ?Style
    {
        return (new Style)
            ->setFontBold()
            ->setFontColor(Color::WHITE)
            ->setBackgroundColor('1B2639');
    }
}
