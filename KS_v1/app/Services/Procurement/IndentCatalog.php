<?php

namespace App\Services\Procurement;

use App\Enums\Procurement\ItemType;
use App\Models\Asset;
use App\Models\Department;
use App\Models\Indent;
use App\Models\ItemMaster;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class IndentCatalog
{
    public const INVALID = 'Please select a valid item from the Item Master. If the required item is unavailable, contact the administrator to add it.';

    public function checkDestination(User $user, int $id): void
    {
        if (! $user->resolvedAllowedToStores()->contains('id', $id)) {
            throw ValidationException::withMessages(['to_store_id' => 'Selected To Store is not allowed.']);
        }
    }

    public function checkStores(User $user, int $from, int $to): void
    {
        $this->checkDestination($user, $to);
        if ($from === $to || ! Department::active()->visibleToUser($user)->whereKey($from)->exists()) {
            throw ValidationException::withMessages(['from_store_id' => 'Select an active, accessible From Store.']);
        }
    }

    public function checkSubmission(Indent $indent, User $actor): void
    {
        $requester = $indent->requestedBy;
        if (! $requester) {
            throw ValidationException::withMessages(['requested_by' => 'Requester is unavailable.']);
        }
        $this->checkStores($requester, (int) $indent->from_store_id, (int) $indent->to_store_id);
        if (! $requester->is($actor)) {
            $this->checkStores($actor, (int) $indent->from_store_id, (int) $indent->to_store_id);
        }

        $lines = $indent->items()->lockForUpdate()->get()->toArray();
        $canonical = $this->validateLines($lines);
        foreach ($canonical as $index => $line) {
            if ($line['category_id'] != $lines[$index]['category_id']
                || $line['unit'] !== $lines[$index]['unit'] || $line['quantity'] < 1) {
                throw ValidationException::withMessages(['items' => self::INVALID]);
            }
        }
    }

    // Item Master is a global catalogue. Organisation assignments apply to inventory.
    public function validateLines(array $lines): array
    {
        if (! $lines) {
            throw ValidationException::withMessages(['items' => self::INVALID]);
        }
        $masters = ItemMaster::active()->with('category')
            ->whereKey(array_filter(array_column($lines, 'item_master_id')))
            ->sharedLock()->get()->keyBy('id');

        foreach ($lines as $index => $line) {
            $master = $masters->get($line['item_master_id'] ?? null);
            if (! $master || $master->item_name !== ($line['item_name'] ?? null)) {
                throw ValidationException::withMessages(["items.$index.item_name" => self::INVALID]);
            }
            $lines[$index] = array_replace($line, [
                'item_master_id' => $master->id,
                'item_name' => $master->item_name,
                'category_id' => $master->category_id,
                'unit' => $master->uom ?: 'Nos',
                'description' => $master->description,
                'item_type' => ItemType::resolve(null, $master->category)->value,
            ]);
        }

        return $lines;
    }

    public function hasCompanyAndBranch(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->companies()->exists()
            && $user->branches()
                ->whereIn('branches.company_id', $user->companies()->select('companies.id'))
                ->exists();
    }

    public function availableAssetsForUser(User $user): Builder
    {
        return Asset::availableForTransfer()
            ->whereIn('assets.company_id', $user->companies()->select('companies.id'))
            ->whereIn('assets.branch_id', $user->branches()->select('branches.id')
                ->whereColumn('branches.company_id', 'assets.company_id'));
    }

    /**
     * Count available branch stock for each item on an existing indent, keyed by normalized item name.
     *
     * @return array<string, int>
     */
    public function availableCountsForIndent(Indent $indent): array
    {
        $requester = $indent->requestedBy;
        if (! $this->hasCompanyAndBranch($requester)) {
            return [];
        }

        $masterIds = $indent->items->pluck('item_master_id')->filter()->unique()->values();
        if ($masterIds->isEmpty()) {
            return [];
        }

        return $this->availableAssetsForUser($requester)
            ->join('item_masters as m', function ($join) {
                $join->on('assets.category_id', '=', 'm.category_id')
                    ->on('assets.asset_type_id', '=', 'm.asset_type_id')
                    ->whereRaw('LOWER(TRIM(assets.asset_name)) = LOWER(TRIM(m.item_name))');
            })
            ->whereIn('m.id', $masterIds)
            ->groupBy('m.item_name')
            ->selectRaw('LOWER(TRIM(m.item_name)) as normalized_name, COUNT(*) as available_count')
            ->pluck('available_count', 'normalized_name')
            ->map(fn ($count) => (int) $count)
            ->all();
    }

    public function suggestions(Collection $items, ?User $user, ?int $store): Collection
    {
        $counts = null;
        if ($items->isNotEmpty() && $this->hasCompanyAndBranch($user)) {
            try {
                // Match the catalogue's composite key across the permitted company and branch.
                $counts = $this->availableAssetsForUser($user)
                    ->join('item_masters as m', function ($join) {
                        $join->on('assets.category_id', '=', 'm.category_id')
                            ->on('assets.asset_type_id', '=', 'm.asset_type_id')
                            ->whereRaw('LOWER(TRIM(assets.asset_name)) = LOWER(TRIM(m.item_name))');
                    })
                    ->whereIn('m.id', $items->pluck('id'))
                    ->groupBy('m.id')
                    ->selectRaw('m.id, COUNT(*) AS available')
                    ->pluck('available', 'm.id');
            } catch (QueryException $e) {
                report($e);
            }
        }

        return $items->map(fn ($item) => [
            'item_master_id' => $item->id,
            'item_name' => $item->item_name,
            'item_code' => $item->item_code,
            'category_name' => $item->category?->category_name,
            'asset_type_name' => $item->assetType?->asset_type_name,
            'unit' => $item->uom ?: 'Nos',
            'stock' => $counts === null ? null : (int) $counts->get($item->id, 0),
        ]);
    }
}
