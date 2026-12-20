<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Ang registry record ng beneficiary — 'yung tao sa likod ng ID, hindi isang login account.
 *
 * Para saan: dito naka-hook ang caseworker assignment, search, NFC card, at archive state.
 * Paano: 'yung visibleTo() scope ang bouncer — Director sees all, Caseworker sees assigned lang.
 */
class Beneficiary extends Model
{
    use SoftDeletes;

    public const REGISTRY_PAGE_SIZE = 25;

    protected $fillable = [
        'beneficiary_id',
        'full_name',
        'sex',
        'registered_at',
        'status',
        'photo_path',
        'birthdate',
        'address',
        'guardian_name',
        'guardian_contact',
        'school',
        'grade_level',
    ];

    protected function casts(): array
    {
        return [
            'registered_at' => 'date',
            'birthdate' => 'date',
            'caseworker_id' => 'integer',
        ];
    }

    public function resolveRouteBinding($value, $field = null)
    {
        // Keep malformed numeric strings from matching a different primary key.
        if (($field ?? $this->getRouteKeyName()) === 'id' && ! ctype_digit((string) $value)) {
            return null;
        }

        return parent::resolveRouteBinding($value, $field);
    }

    /** @return BelongsTo<User, $this> */
    public function caseworker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caseworker_id');
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, ?User $user): Builder
    {
        if (! $user?->canAccessStaff()) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isProjectDirector()) {
            return $query;
        }

        // Explicitly exclude archives even on historical withTrashed relations.
        return $query->where($query->qualifyColumn('caseworker_id'), $user->id)
            ->whereNull($query->qualifyColumn('deleted_at'));
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeMatchingSearch(Builder $query, string $search): Builder
    {
        return $query->when($search !== '', fn ($query) => $query->where(function ($query) use ($search) {
            $query->where('beneficiary_id', 'like', '%'.$search.'%')
                ->orWhere('full_name', 'like', '%'.$search.'%');
        }));
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeMatchingRegistrySearch(Builder $query, string $search): Builder
    {
        if ($search === '') {
            return $query;
        }

        $pattern = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $direct = (clone $query)->where(fn (Builder $matches) => $matches
            ->whereRaw("beneficiary_id LIKE ? ESCAPE '!'", [$pattern])
            ->orWhereRaw("LOWER(full_name) LIKE LOWER(?) ESCAPE '!'", [$pattern]));

        $terms = self::registryNameWords($search);
        if (strlen($search) > 100 || preg_match('/\p{N}/u', $search)
            || ! array_filter($terms, fn (string $word): bool => strlen($word) >= 4) || $direct->exists()) {
            return $direct;
        }

        $ranked = [];
        foreach ((clone $query)->select(['beneficiaries.id', 'beneficiaries.full_name'])->toBase()->cursor() as $record) {
            $words = self::registryNameWords($record->full_name);
            $score = 0;
            foreach ($terms as $term) {
                if (in_array($term, $words, true)) {
                    continue;
                }
                if (strlen($term) < 4 || ! array_filter($words, fn (string $word): bool => self::isOneRegistryTypo($term, $word))) {
                    continue 2;
                }
                $score++;
            }
            $ranked[$score][] = (int) $record->id;
        }

        if ($ranked === []) {
            return $direct;
        }

        $query->whereIntegerInRaw('beneficiaries.id', array_merge(...array_values($ranked)));
        if (count($ranked) > 1) {
            $rankOrder = 'CASE';
            foreach ($ranked as $score => $ids) {
                $rankOrder .= ' WHEN beneficiaries.id IN ('.implode(',', $ids).') THEN '.$score;
            }
            $query->orderByRaw($rankOrder.' END');
        }

        return $query;
    }

    /** @return list<string> */
    private static function registryNameWords(string $name): array
    {
        return preg_split('/[^a-z]+/', strtolower(Str::ascii($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private static function isOneRegistryTypo(string $term, string $word): bool
    {
        if (levenshtein($term, $word) === 1) {
            return true;
        }

        $offset = strspn($term ^ $word, "\0");

        return strlen($term) === strlen($word) && $offset + 1 < strlen($term)
            && $term[$offset] === $word[$offset + 1] && $term[$offset + 1] === $word[$offset]
            && substr($term, $offset + 2) === substr($word, $offset + 2);
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeAlphabetical(Builder $query): Builder
    {
        return $query->orderBy('full_name')->orderBy('id');
    }
}
