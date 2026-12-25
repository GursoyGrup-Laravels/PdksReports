<?php

namespace App\Models\Scopes;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Tablo araması: veritabanı "ı" ile "i" harfini farklı saydığı için ikisi de "i" kabul edilir.
 * Ş/s, Ç/c, Ğ/g, Ü/u, Ö/o, İ/i ve büyük-küçük harf eşitliğini veritabanı karşılaştırması zaten sağlar.
 */
class TurkishSearch
{
    /**
     * Filament sütununun searchable(query: ...) parametresi için; ilişki sütunları "ilişki.sütun" yazılır.
     */
    public static function in(string ...$columns): Closure
    {
        return fn (Builder $query, string $search): Builder => $query->where(function (Builder $query) use ($columns, $search): void {
            foreach ($columns as $column) {
                $query->orWhere(fn (Builder $query): Builder => static::matchColumn($query, $column, $search));
            }
        });
    }

    /**
     * Sicil ve TC numarası rakam içerir; harfli aramada bu sütunları taramak yalnızca zaman kaybıdır.
     */
    public static function whenNumeric(Closure $constraint): Closure
    {
        return fn (Builder $query, string $search): Builder => preg_match('/\d/', $search)
            ? $constraint($query, $search)
            : $query->whereRaw('1 = 0');
    }

    private static function matchColumn(Builder $query, string $column, string $search): Builder
    {
        if (str_contains($column, '.')) {
            return $query->whereHas(
                str($column)->beforeLast('.')->toString(),
                fn (Builder $query): Builder => static::matchColumn($query, str($column)->afterLast('.')->toString(), $search),
            );
        }

        $column = $query->getQuery()->getGrammar()->wrap($query->qualifyColumn($column));

        return $query->whereRaw("replace({$column}, 'ı', 'i') like ?", ['%'.addcslashes(str_replace('ı', 'i', $search), '\\%_').'%']);
    }
}
