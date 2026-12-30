<?php

namespace App\Services;

use App\Enums\ManagerStatusEnum;
use App\Models\Employee;
use App\Models\Scopes\AuthorizedEmployeeScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Personelin TC numarasındaki sorunu bulur ve açıklar. Süzme veritabanında, açıklama PHP'de yapılır; ikisi aynı kuralı uygular.
 * İşten ayrılıp yeniden giren kişinin eski ve yeni sicili aynı TC'yi taşır; bu yüzden yalnızca birden çok aktif
 * personelde geçen TC mükerrer sayılır.
 */
class TcNoCheck
{
    public const ANY = 'any';

    public const MISSING = 'missing';

    public const INVALID = 'invalid';

    public const DUPLICATE = 'duplicate';

    /**
     * Aynı uydurma numara onlarca kişiye girilmiş olabilir; açıklamada en fazla bu kadar sicil yazılır.
     */
    private const CODE_LIMIT = 5;

    /**
     * @var Collection<string, Collection<int, Employee>>|null
     */
    private ?Collection $duplicates = null;

    /**
     * @var array<int, int>|null
     */
    private ?array $visibleIds = null;

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::ANY => __('ui.tc_issue_any'),
            self::MISSING => __('ui.tc_issue_missing'),
            self::INVALID => __('ui.tc_issue_invalid'),
            self::DUPLICATE => __('ui.tc_issue_duplicate'),
        ];
    }

    public static function filter(Builder $query, ?string $issue): Builder
    {
        return match ($issue) {
            self::MISSING => static::whereMissing($query),
            self::INVALID => static::whereInvalid($query),
            self::DUPLICATE => static::whereDuplicate($query),
            self::ANY => $query->where(fn (Builder $query): Builder => $query
                ->where(fn (Builder $query): Builder => static::whereMissing($query))
                ->orWhere(fn (Builder $query): Builder => static::whereInvalid($query))
                ->orWhere(fn (Builder $query): Builder => static::whereDuplicate($query))),
            default => $query,
        };
    }

    /**
     * Metinde TC numarası geçmez; başka personelin sicili de yalnızca kullanıcının kapsamındaysa yazılır.
     */
    public function describe(Employee $employee, User $viewer): ?string
    {
        $tcNo = trim((string) $employee->tc_no);

        if ($tcNo === '') {
            return __('ui.tc_note_missing');
        }

        $notes = array_filter([static::formatProblem($tcNo), $this->duplicateNote($employee, $tcNo, $viewer)]);

        return $notes === [] ? null : implode(' ', $notes);
    }

    private static function formatProblem(string $tcNo): ?string
    {
        if (preg_match('/^[0-9]+$/', $tcNo) !== 1) {
            return __('ui.tc_note_characters');
        }

        if (strlen($tcNo) !== 11) {
            return __('ui.tc_note_length', ['count' => strlen($tcNo)]);
        }

        if ($tcNo[0] === '0') {
            return __('ui.tc_note_zero');
        }

        $digits = array_map('intval', str_split($tcNo));
        $odd = $digits[0] + $digits[2] + $digits[4] + $digits[6] + $digits[8];
        $even = $digits[1] + $digits[3] + $digits[5] + $digits[7];
        $isValid = ($odd * 7 + $even * 9) % 10 === $digits[9] && array_sum(array_slice($digits, 0, 10)) % 10 === $digits[10];

        return $isValid ? null : __('ui.tc_note_checksum');
    }

    private function duplicateNote(Employee $employee, string $tcNo, User $viewer): ?string
    {
        $this->duplicates ??= static::whereDuplicate(Employee::query())->get(['id', 'emp_code', 'tc_no'])
            ->groupBy(fn (Employee $employee): string => 'tc'.trim((string) $employee->tc_no));

        $sharing = $this->duplicates->get('tc'.$tcNo);

        if ($sharing === null || ! $sharing->contains('id', $employee->id)) {
            return null;
        }

        $this->visibleIds ??= AuthorizedEmployeeScope::apply(
            Employee::query()->whereKey($this->duplicates->flatten()->pluck('id')),
            $viewer,
        )->pluck('id')->all();

        $codes = $sharing->where('id', '!=', $employee->id)->whereIn('id', $this->visibleIds)->pluck('emp_code')->filter();

        return match (true) {
            $codes->isEmpty() => __('ui.tc_note_duplicate'),
            $codes->count() > self::CODE_LIMIT => __('ui.tc_note_duplicate_many', [
                'codes' => $codes->take(self::CODE_LIMIT)->implode(', '),
                'count' => $codes->count() - self::CODE_LIMIT,
            ]),
            default => __('ui.tc_note_duplicate_codes', ['codes' => $codes->implode(', ')]),
        };
    }

    private static function whereMissing(Builder $query): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->whereNull('employees.tc_no')
            ->orWhereRaw("trim(employees.tc_no) = ''"));
    }

    private static function whereInvalid(Builder $query): Builder
    {
        $digit = fn (int $position): string => "substr(trim(employees.tc_no), {$position}, 1)";
        $sum = fn (int ...$positions): string => '('.implode(' + ', array_map($digit, $positions)).')';

        return $query
            ->whereRaw("trim(employees.tc_no) <> ''")
            ->whereRaw("case
                when trim(employees.tc_no) not regexp '^[1-9][0-9]{10}$' then 1
                when ({$sum(1, 3, 5, 7, 9)} * 7 + {$sum(2, 4, 6, 8)} * 9) % 10 <> {$digit(10)} then 1
                when {$sum(...range(1, 10))} % 10 <> {$digit(11)} then 1
                else 0 end = 1");
    }

    private static function whereDuplicate(Builder $query): Builder
    {
        return static::active($query)->whereIn('employees.tc_no', static::active(Employee::query())
            ->whereRaw("trim(employees.tc_no) <> ''")
            ->groupBy('employees.tc_no')
            ->havingRaw('count(*) > 1')
            ->select('employees.tc_no'));
    }

    private static function active(Builder $query): Builder
    {
        return $query->where('employees.status', ManagerStatusEnum::ACTIVE)->inSource();
    }
}
