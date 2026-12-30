<?php

namespace App\Models\Fees;

use App\Core\Tenancy\BelongsToBranch;
use App\Core\Tenancy\BelongsToTenant;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Students\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FeeInvoice extends Model
{
    use BelongsToBranch, BelongsToTenant;

    public const STATUSES = ['unpaid' => 'Unpaid', 'partial' => 'Partly paid', 'paid' => 'Paid', 'cancelled' => 'Cancelled'];

    protected $fillable = ['student_id', 'session_id', 'class_id', 'section_id', 'invoice_no', 'kind', 'period', 'dedupe_key', 'title', 'issue_date', 'due_date', 'subtotal', 'discount', 'late_fee', 'total', 'paid', 'status', 'parent_id', 'run_id', 'created_by'];

    protected function casts(): array
    {
        return ['issue_date' => 'date', 'due_date' => 'date', 'cancelled_at' => 'datetime', 'subtotal' => 'decimal:2', 'discount' => 'decimal:2', 'late_fee' => 'decimal:2', 'total' => 'decimal:2', 'paid' => 'decimal:2'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(FeeInvoiceItem::class, 'invoice_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(FeePaymentAllocation::class, 'invoice_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope('branch')->withTrashed();
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id')->withoutGlobalScope('branch')->withTrashed();
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class)->withTrashed();
    }

    public function balance(): float
    {
        return $this->status === 'cancelled' ? 0.0 : max(0, round((float) $this->total - (float) $this->paid, 2));
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', ['unpaid', 'partial']);
    }

    /** Recalculate total and status from items, late fee and allocations. */
    public function recalculate(): void
    {
        $items = $this->items()->get();
        $this->subtotal = round($items->sum('amount'), 2);
        $this->discount = round($items->sum('discount'), 2);
        $this->total = round(max(0, $this->subtotal - $this->discount + (float) $this->late_fee), 2);
        $this->paid = round((float) FeePaymentAllocation::query()->where('invoice_id', $this->id)
            ->whereHas('payment', fn ($q) => $q->where('status', 'valid'))->selectRaw('coalesce(sum(amount + discount), 0) s')->value('s'), 2);
        if ($this->status !== 'cancelled') {
            $this->status = $this->paid <= 0 ? 'unpaid' : ($this->paid + 0.001 >= (float) $this->total ? 'paid' : 'partial');
        }
        $this->save();
    }
}
