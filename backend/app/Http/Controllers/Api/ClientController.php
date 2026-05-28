<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class ClientController extends Controller {
    public function index(Request $request): JsonResponse {
        $q = Client::withCount(['projects','invoices']);
        if($request->search) $q->where('company_name','like','%'.$request->search.'%')->orWhere('email','like','%'.$request->search.'%');
        if($request->status) $q->where('status',$request->status);
        return response()->json($q->latest()->paginate($request->per_page??15));
    }
    public function store(Request $request): JsonResponse {
        $data = $request->validate(['company_name'=>'required|string','email'=>'nullable|email','phone'=>'nullable|string','website'=>'nullable|string','address'=>'nullable|string','city'=>'nullable|string','state'=>'nullable|string','zip'=>'nullable|string','country'=>'nullable|string','currency'=>'nullable|string|size:3','status'=>'in:active,inactive','vat_number'=>'nullable|string','notes'=>'nullable|string']);
        return response()->json(Client::create($data),201);
    }
    public function show(Client $client): JsonResponse { return response()->json($client->loadCount(['projects','invoices'])); }
    public function update(Request $request, Client $client): JsonResponse { $client->update($request->all()); return response()->json($client->fresh()); }
    public function destroy(Client $client): JsonResponse { $client->delete(); return response()->json(null,204); }
    public function projects(Client $client): JsonResponse { return response()->json($client->projects()->withCount('tasks')->latest()->get()); }
    public function invoices(Request $request, Client $client): JsonResponse {
        $q = $client->invoices();
        if ($request->status && $request->status !== 'all') {
            $q->where('status', $request->status);
        }
        return response()->json($q->latest()->paginate($request->per_page ?? 10));
    }
    public function contacts(Client $client): JsonResponse { return response()->json($client->contacts); }
    public function statement(Request $request, Client $client): JsonResponse {
        $q = $client->invoices()->with('payments');

        if ($request->status && $request->status !== 'all') {
            $q->where('status', $request->status);
        }
        if ($request->from_date) {
            $q->whereDate('date', '>=', $request->from_date);
        }
        if ($request->to_date) {
            $q->whereDate('date', '<=', $request->to_date);
        }

        $invoices = $q->latest()->get();

        $totalInvoiced  = $invoices->sum('total');
        $totalPaid      = $invoices->flatMap->payments->sum('amount');
        $amountDue      = $totalInvoiced - $totalPaid;

        $statusCounts = $client->invoices()->selectRaw('status, count(*) as count')
            ->groupBy('status')->pluck('count', 'status');

        return response()->json([
            'client'   => $client,
            'invoices' => $invoices,
            'summary'  => [
                'total_invoiced' => round($totalInvoiced, 2),
                'total_paid'     => round($totalPaid, 2),
                'amount_due'     => round($amountDue, 2),
            ],
            'status_counts' => $statusCounts,
            'available_filters' => [
                ['value' => 'all',       'label' => 'All'],
                ['value' => 'unpaid',    'label' => 'Unpaid'],
                ['value' => 'paid',      'label' => 'Paid'],
                ['value' => 'partial',   'label' => 'Partially Paid'],
                ['value' => 'overdue',   'label' => 'Overdue'],
                ['value' => 'cancelled', 'label' => 'Cancelled'],
                ['value' => 'draft',     'label' => 'Draft'],
            ],
        ]);
    }
}