<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class InvoiceController extends Controller {
    public function index(Request $request): JsonResponse {
        $q = Invoice::with('client');

        if ($request->status && $request->status !== 'all') {
            $q->where('status', $request->status);
        }
        if ($request->client_id) {
            $q->where('client_id', $request->client_id);
        }
        if ($request->search) {
            $q->where(function ($query) use ($request) {
                $query->where('number', 'like', '%'.$request->search.'%')
                      ->orWhereHas('client', fn($c) => $c->where('company_name', 'like', '%'.$request->search.'%'));
            });
        }
        if ($request->from_date) {
            $q->whereDate('date', '>=', $request->from_date);
        }
        if ($request->to_date) {
            $q->whereDate('date', '<=', $request->to_date);
        }

        return response()->json($q->latest()->paginate($request->per_page ?? 15));
    }
    public function store(Request $request): JsonResponse {
        $data = $request->validate([
            'client_id'     => 'required|exists:clients,id',
            'project_id'    => 'nullable|exists:projects,id',
            'number'        => 'required|string|unique:invoices',
            'status'        => 'in:draft,unpaid,paid,overdue,partial,cancelled',
            'date'          => 'required|date',
            'due_date'      => 'required|date',
            'subtotal'      => 'numeric',
            'discount'      => 'numeric',
            'discount_type' => 'in:percent,fixed',
            'tax'           => 'numeric',
            'total'         => 'numeric',
            'currency'      => 'string|size:3',
            'terms'         => 'nullable|string',
            'client_note'   => 'nullable|string',
            'items'         => 'array',
            'items.*.description'      => 'required|string',
            'items.*.long_description' => 'nullable|string',
            'items.*.qty'              => 'numeric',
            'items.*.rate'             => 'numeric',
            'items.*.unit'             => 'nullable|string',
        ]);
        $invoice = Invoice::create(collect($data)->except('items')->toArray());
        if (!empty($data['items'])) {
            $invoice->items()->createMany($data['items']);
        }
        return response()->json($invoice->load('items', 'client'), 201);
    }
    public function show(Invoice $invoice): JsonResponse {
        return response()->json($invoice->load('client', 'items', 'payments'));
    }
    public function update(Request $request, Invoice $invoice): JsonResponse {
        $invoice->update($request->except('items'));
        if ($request->has('items')) {
            $invoice->items()->delete();
            $invoice->items()->createMany($request->items);
        }
        return response()->json($invoice->fresh()->load('client', 'items'));
    }
    public function destroy(Invoice $invoice): JsonResponse {
        $invoice->delete();
        return response()->json(null, 204);
    }
    public function send(Invoice $invoice): JsonResponse {
        if ($invoice->status === 'draft') {
            $invoice->update(['status' => 'unpaid']);
        }
        return response()->json(['message' => 'Invoice sent', 'invoice' => $invoice->fresh()]);
    }
    public function markPaid(Invoice $invoice): JsonResponse {
        $invoice->update(['status' => 'paid']);
        return response()->json($invoice->fresh());
    }
    public function duplicate(Invoice $invoice): JsonResponse {
        $new = $invoice->replicate();
        $new->number = 'INV-' . str_pad(Invoice::max('id') + 1, 6, '0', STR_PAD_LEFT);
        $new->status = 'draft';
        $new->portal_token = null;
        $new->save();
        foreach ($invoice->items as $item) {
            $new->items()->create($item->only(['description', 'long_description', 'qty', 'rate', 'unit']));
        }
        return response()->json($new->load('client', 'items'), 201);
    }
    public function recordPayment(Request $request, Invoice $invoice): JsonResponse {
        $data = $request->validate([
            'amount'         => 'required|numeric|min:0.01',
            'date'           => 'required|date',
            'payment_method' => 'string',
            'transaction_id' => 'nullable|string',
            'note'           => 'nullable|string',
        ]);
        $invoice->payments()->create($data);
        $totalPaid = $invoice->payments()->sum('amount');
        if ($totalPaid >= $invoice->total) {
            $invoice->update(['status' => 'paid']);
        } else {
            $invoice->update(['status' => 'partial']);
        }
        return response()->json($invoice->fresh()->load('payments'));
    }
    public function pdf(Invoice $invoice): JsonResponse {
        return response()->json($invoice->load('client', 'items', 'payments'));
    }
}
