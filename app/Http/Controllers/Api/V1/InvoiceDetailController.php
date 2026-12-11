<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreInvoiceDetailRequest;
use App\Http\Requests\UpdateInvoiceDetailRequest;
use App\Http\Resources\InvoiceDetailResource;
use App\Models\Invoice;
use App\Models\InvoiceDetail;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Righe di una fattura, una alla volta: /invoices/{invoice}/details/{detail}.
 *
 * Le rotte sono "scoped": Laravel cerca la riga dentro $invoice->details(),
 * quindi una riga di un'altra fattura risponde 404.
 * Ogni modifica ricalcola i totali della testata.
 */
class InvoiceDetailController extends Controller
{
    public function index(Invoice $invoice): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', [InvoiceDetail::class, $invoice]);

        return InvoiceDetailResource::collection($invoice->details);
    }

    /**
     * Aggiunge la riga in fondo alla fattura.
     */
    public function store(StoreInvoiceDetailRequest $request, Invoice $invoice): InvoiceDetailResource
    {
        $detail = DB::transaction(function () use ($request, $invoice): InvoiceDetail {
            Invoice::query()->whereKey($invoice->id)->lockForUpdate()->first();

            $detail = $invoice->details()->create([
                ...$request->validated(),
                'line_number' => (int) $invoice->details()->max('line_number') + 1,
                'total_price' => $this->totalPrice($request->validated()),
            ]);

            $invoice->recalculateTotals();

            return $detail;
        });

        return new InvoiceDetailResource($detail);
    }

    public function show(Invoice $invoice, InvoiceDetail $detail): InvoiceDetailResource
    {
        Gate::authorize('view', $detail);

        return new InvoiceDetailResource($detail);
    }

    public function update(UpdateInvoiceDetailRequest $request, Invoice $invoice, InvoiceDetail $detail): InvoiceDetailResource
    {
        DB::transaction(function () use ($request, $invoice, $detail): void {
            $detail->update([
                ...$request->validated(),
                'total_price' => $this->totalPrice($request->validated()),
            ]);

            $invoice->recalculateTotals();
        });

        return new InvoiceDetailResource($detail);
    }

    /**
     * Elimina la riga e fa scalare di uno quelle successive, così la numerazione resta 1, 2, 3…
     */
    public function destroy(Invoice $invoice, InvoiceDetail $detail): Response
    {
        Gate::authorize('delete', $detail);

        DB::transaction(function () use ($invoice, $detail): void {
            $detail->delete();

            $invoice->details()
                ->where('line_number', '>', $detail->line_number)
                ->get()
                ->each(fn (InvoiceDetail $followingDetail) => $followingDetail->decrement('line_number'));

            $invoice->recalculateTotals();
        });

        return response()->noContent();
    }

    /**
     * @param  array{quantity: numeric-string|int|float, unit_price: numeric-string|int|float, discount_percentage?: numeric-string|int|float|null}  $line
     */
    private function totalPrice(array $line): float
    {
        return InvoiceDetail::calculateTotalPrice($line['quantity'], $line['unit_price'], $line['discount_percentage'] ?? null);
    }
}
