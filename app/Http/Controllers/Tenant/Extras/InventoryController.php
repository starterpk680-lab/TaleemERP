<?php

namespace App\Http\Controllers\Tenant\Extras;

use App\Http\Controllers\Controller;
use App\Models\Extras\InventoryItem;
use App\Models\Extras\InventoryMovement;
use App\Support\LocalDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/** Inventory: items, stock in / issue / adjust, low-stock list, movement history. */
class InventoryController extends Controller
{
    public function index(Request $request): Response|JsonResponse
    {
        $u = $request->user();
        $search = trim((string) $request->query('search'));
        $items = InventoryItem::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
            ->when($request->query('category'), fn ($q, $c) => $q->where('category', $c))
            ->when($request->boolean('low'), fn ($q) => $q->where('min_stock', '>', 0)->whereColumn('stock', '<=', 'min_stock'))
            ->orderBy('category')->orderBy('name')->get();
        $itemId = $request->integer('item');
        $history = $itemId ? InventoryMovement::query()->whereIn('item_id', InventoryItem::query()->select('id'))->where('item_id', $itemId)->with('user:id,name')->latest('date')->latest('id')->limit(50)->get() : collect();

        return $this->respondPage($request, 'tenant/inventory/index', [
            'items' => $items->map(fn (InventoryItem $i) => ['id' => $i->id, 'name' => $i->name, 'category' => $i->category, 'unit' => $i->unit, 'location' => $i->location, 'min_stock' => $i->min_stock, 'stock' => $i->stock, 'low' => $i->isLow()]),
            'history' => $history->map(fn (InventoryMovement $m) => ['id' => $m->id, 'type' => $m->type, 'quantity' => $m->quantity, 'unit_cost' => $m->unit_cost, 'date' => $m->date->toDateString(), 'party' => $m->party, 'note' => $m->note, 'by' => $m->user?->name]),
            'historyItem' => $itemId ?: null,
            'categories' => InventoryItem::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'lowCount' => InventoryItem::query()->where('min_stock', '>', 0)->whereColumn('stock', '<=', 'min_stock')->count(),
            'filters' => ['search' => $search ?: null, 'category' => $request->query('category'), 'low' => $request->boolean('low')],
            'today' => LocalDate::today()->toDateString(),
            'can' => ['create' => $u->is_owner || $u->hasPermission('inventory.create'), 'edit' => $u->is_owner || $u->hasPermission('inventory.edit'), 'delete' => $u->is_owner || $u->hasPermission('inventory.delete')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->itemData($request) + $request->validate(['opening_stock' => ['nullable', 'numeric', 'min:0', 'max:9999999']]);
        DB::transaction(function () use ($data, $request) {
            $item = InventoryItem::query()->create(collect($data)->except('opening_stock')->all());
            if (($data['opening_stock'] ?? 0) > 0) {
                $this->move($item, 'in', (float) $data['opening_stock'], ['date' => LocalDate::today()->toDateString(), 'note' => 'Opening stock'], $request->user()->id);
            }
        });
        $this->toast('Item added.');

        return back();
    }

    public function update(Request $request, InventoryItem $item): RedirectResponse
    {
        $item->update($this->itemData($request));
        $this->toast('Item updated.');

        return back();
    }

    public function destroy(InventoryItem $item): RedirectResponse
    {
        $item->delete();
        $this->toast('Item removed. Its history is kept.');

        return back();
    }

    public function movement(Request $request, InventoryItem $item): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(InventoryMovement::TYPES))],
            'quantity' => ['required', 'numeric', 'not_in:0', 'min:-9999999', 'max:9999999'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.LocalDate::today()->toDateString()],
            'party' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:200'],
        ]);
        if ($data['type'] !== 'adjust' && $data['quantity'] < 0) {
            throw ValidationException::withMessages(['quantity' => 'Enter a positive quantity.']);
        }
        if ($data['type'] === 'adjust' && blank($data['note'] ?? null)) {
            throw ValidationException::withMessages(['note' => 'Say why the stock is being adjusted.']);
        }
        DB::transaction(function () use ($item, $data, $request) {
            $fresh = InventoryItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $qty = $data['type'] === 'out' ? -abs((float) $data['quantity']) : (float) $data['quantity'];
            if ($fresh->stock + $qty < 0) {
                throw ValidationException::withMessages(['quantity' => 'Only '.rtrim(rtrim(number_format($fresh->stock, 2, '.', ''), '0'), '.')." {$fresh->unit} in stock."]);
            }
            $this->move($fresh, $data['type'], $qty, $data, $request->user()->id);
        });
        $this->toast(['in' => 'Stock added.', 'out' => 'Issue recorded.', 'adjust' => 'Stock adjusted.'][$data['type']]);

        return back();
    }

    private function move(InventoryItem $item, string $type, float $signedQty, array $d, int $by): void
    {
        InventoryMovement::query()->create(['item_id' => $item->id, 'type' => $type, 'quantity' => $signedQty, 'unit_cost' => $d['unit_cost'] ?? null, 'date' => $d['date'], 'party' => $d['party'] ?? null, 'note' => $d['note'] ?? null, 'created_by' => $by]);
        $item->forceFill(['stock' => round($item->stock + $signedQty, 2)])->save();
    }

    private function itemData(Request $request): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'category' => ['nullable', 'string', 'max:60'], 'unit' => ['required', 'string', 'max:20'],
            'location' => ['nullable', 'string', 'max:60'], 'min_stock' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);

        return ['min_stock' => (float) ($d['min_stock'] ?? 0)] + $d;
    }
}
