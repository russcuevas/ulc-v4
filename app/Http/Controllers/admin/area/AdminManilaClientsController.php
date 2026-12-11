<?php

namespace App\Http\Controllers\admin\area;

use App\Http\Controllers\Controller;
use App\Models\Clients;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Collector;
use App\Models\Secretary;
use App\Notifications\NewClientNotification;

class AdminManilaClientsController extends Controller
{
    public function AdminManilaClientsPage($id)
    {
        $area = DB::table('areas')
            ->where('id', $id)
            ->select('areas_name', 'location_name')
            ->first();

        $areas_name = $area->areas_name ?? 'Unknown Area';
        $location_name = $area->location_name ?? 'Unknown Location';

        $matchedAreaIds = DB::table('areas')
            ->where('location_name', $location_name)
            ->where('areas_name', $areas_name)
            ->pluck('id')
            ->toArray();

        $clients = Clients::whereIn('area_id', $matchedAreaIds)->get();

        $allAreas = DB::table('areas')
            ->select(DB::raw('MIN(id) as id'), 'location_name', 'areas_name')
            ->groupBy('location_name', 'areas_name')
            ->orderBy('location_name')
            ->orderBy('areas_name')
            ->get()
            ->sortBy('areas_name', SORT_NATURAL);

        // Pass the current area ID and all areas to the view
        return view('admin.areas.manila.clients', compact('clients', 'areas_name', 'location_name', 'id', 'allAreas'));
    }

    public function AdminManilaAddClientRequest(Request $request, $id)
    {
        // Validate input
        $request->validate([
            'fullname'       => 'required|string|max:255',
            'phone'          => 'required|digits:11',
            'phone_number_2' => 'nullable|digits:11',
            'area_id'        => "required|exists:areas,id|in:$id", // must be exactly the current area ID
            'gender'         => 'required|string',
            'loan_from'      => 'required|date',
            'loan_to'        => 'required|date|after_or_equal:loan_from',
            'loan_amount'    => 'required|numeric|min:1',
            'balance'        => 'required|numeric|min:0',
            'daily'          => 'nullable|numeric|min:0',
            'loan_terms'     => 'required|numeric',
            'pn_number'      => 'required|string|unique:clients_loans,pn_number',
            'release_number' => 'required|string|unique:clients_loans,release_number',
        ]);


        DB::transaction(function () use ($request) {

            $clientId = DB::table('clients')->insertGetId([
                'fullname'   => $request->fullname,
                'phone'      => $request->phone,
                'phone_number_2' => $request->phone_number_2,
                'area_id'    => $request->area_id,
                'gender'     => $request->gender,
                'created_by' => 'Admin',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('clients_loans')->insert([
                'client_id'      => $clientId,
                'pn_number'      => $request->pn_number,
                'release_number' => $request->release_number,
                'loan_from'      => $request->loan_from,
                'loan_to'        => $request->loan_to,
                'loan_amount'    => $request->loan_amount,
                'balance'        => $request->balance,
                'daily'          => $request->daily,
                'principal'      => $request->loan_amount,
                'loan_terms'     => $request->loan_terms,
                'loan_status'    => 'new',
                'status' => 'unpaid',
                'created_by'     => 'Admin',
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
            // Create a single shared notification for the area so both admin and secretary see it
            try {
                $client = DB::table('clients')->where('id', $clientId)->first();
                $areaId = $client->area_id ?? null;
                DB::table('area_notifications')->insert([
                    'area_id' => $areaId,
                    'type' => 'new_client',
                    'data' => json_encode([
                        'client_id' => $clientId,
                        'message' => 'New client added: ' . ($client->fullname ?? 'Client'),
                    ]),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            } catch (\Exception $e) {
                // Do not block on notification failure
            }
        });

        return redirect()->back()->with('success', 'Client added successfully.');
    }

    public function AdminManilaViewClientLoans($id)
    {
        $client = DB::table('clients')
            ->where('id', $id)
            ->first();

        if (!$client) {
            return redirect()->back()->with('error', 'Client not found.');
        }

        $area = DB::table('areas')
            ->where('id', $client->area_id)
            ->select('areas_name', 'location_name')
            ->first();

        $areas_name = $area->areas_name ?? 'Unknown Area';
        $location_name = $area->location_name ?? 'Unknown Location';

        $loans = DB::table('clients_loans')
            ->where('client_id', $id)
            ->orderBy('created_at', 'desc')
            ->get();

        $allAreas = DB::table('areas')
            ->select(DB::raw('MIN(id) as id'), 'location_name', 'areas_name')
            ->groupBy('location_name', 'areas_name')
            ->orderBy('location_name')
            ->orderBy('areas_name')
            ->get()
            ->sortBy('areas_name', SORT_NATURAL);

        return view('admin.areas.manila.view_loans', compact('areas_name', 'location_name', 'client', 'loans', 'allAreas'));
    }

    private function isSaAreaName(?string $areaName): bool
    {
        if (empty($areaName)) {
            return false;
        }

        return (bool) preg_match('/(?:^|[^a-zA-Z])SA(?:\d|[^a-zA-Z]|$)/i', trim($areaName));
    }

    public function AdminManilaUpdateClientRequest(Request $request, $id)
    {
        $request->validate([
            'fullname' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'phone_number_2' => 'nullable|string|max:20',
            'gender' => 'required|string',
            'area_id' => 'nullable|exists:areas,id',
            'from_sa' => 'nullable|boolean',
            // Loan validation if loan_id is present
            'loan_id' => 'nullable|exists:clients_loans,id',
            'pn_number' => 'required_with:loan_id|string|unique:clients_loans,pn_number,' . $request->loan_id,
            'release_number' => 'required_with:loan_id|string|unique:clients_loans,release_number,' . $request->loan_id,
            'loan_from' => 'required_with:loan_id|date',
            'loan_to' => 'required_with:loan_id|date|after_or_equal:loan_from',
            'loan_amount' => 'required_with:loan_id|numeric|min:1',
            'balance' => 'required_with:loan_id|numeric|min:0',
            'daily' => 'required_with:loan_id|numeric|min:0',
            'loan_terms' => 'required_with:loan_id|numeric|min:1',
        ]);

        DB::transaction(function () use ($request, $id) {
            $client = Clients::findOrFail($id);
            $clientUpdate = [
                'fullname' => $request->fullname,
                'phone' => $request->phone,
                'phone_number_2' => $request->phone_number_2,
                'gender' => $request->gender,
                'from_sa' => $request->boolean('from_sa'),
            ];

            if ($request->filled('area_id')) {
                $clientUpdate['area_id'] = $request->area_id;
            }

            $client->update($clientUpdate);

            if ($request->has('loan_id')) {
                DB::table('clients_loans')
                    ->where('id', $request->loan_id)
                    ->update([
                        'pn_number' => $request->pn_number,
                        'release_number' => $request->release_number,
                        'loan_from' => $request->loan_from,
                        'loan_to' => $request->loan_to,
                        'loan_amount' => $request->loan_amount,
                        'balance' => $request->balance,
                        'daily' => $request->daily,
                        'loan_terms' => $request->loan_terms,
                        'updated_at' => now(),
                    ]);
            }
        });

        return back()->with('success', 'Information updated successfully!');
    }

    public function AdminReassignClientArea(Request $request, $id)
    {
        $request->validate([
            'area_id' => 'required|exists:areas,id',
        ]);

        $client = Clients::findOrFail($id);
        $oldArea = DB::table('areas')->where('id', $client->area_id)->first();
        $newArea = DB::table('areas')->where('id', $request->area_id)->first();

        $oldName = $oldArea ? ($oldArea->location_name . ' - ' . $oldArea->areas_name) : 'Unknown Area';
        $newName = $newArea ? ($newArea->location_name . ' - ' . $newArea->areas_name) : 'Unknown Area';

        $updateData = [
            'area_id' => $request->area_id,
        ];

        // Automatically tag client as FROM SA when transferred from any SA area (e.g. FC-SA1) to a regular area (e.g. FC1)
        if ($this->isSaAreaName($oldArea->areas_name ?? null) && !$this->isSaAreaName($newArea->areas_name ?? null)) {
            $updateData['from_sa'] = true;
        }

        $client->update($updateData);

        try {
            DB::table('area_notifications')->insert([
                'area_id' => $request->area_id,
                'type' => 'client_reassigned',
                'data' => json_encode([
                    'client_id' => $client->id,
                    'message' => "Client {$client->fullname} was transferred from {$oldName} to {$newName}.",
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Exception $e) {
            // Do not block on notification failure
        }

        return redirect()->back()->with('success', "Client {$client->fullname} successfully moved to {$newName}! All loan and payment history is preserved.");
    }

    public function AdminManilaSubmitRenewLoan(Request $request, $clientId)
    {
        $request->validate([
            'pn_number'      => 'required|string|unique:clients_loans,pn_number',
            'release_number' => 'required|string|unique:clients_loans,release_number',
            'loan_from'      => 'required|date',
            'loan_to'        => 'required|date|after_or_equal:loan_from',
            'loan_amount'    => 'required|numeric|min:1',
            'balance'        => 'required|numeric|min:0',
            'daily'          => 'required|numeric|min:0',
            'loan_terms'     => 'required|numeric|min:1',
        ]);

        $lastLoan = DB::table('clients_loans')
            ->where('client_id', $clientId)
            ->orderBy('id', 'desc')
            ->first();

        $lastSavings = $lastLoan ? ($lastLoan->savings_balance ?? 0.00) : 0.00;

        DB::table('clients_loans')->insert([
            'client_id'      => $clientId,
            'pn_number'      => $request->pn_number,
            'release_number' => $request->release_number,
            'loan_from'      => $request->loan_from,
            'loan_to'        => $request->loan_to,
            'loan_amount'    => $request->loan_amount,
            'balance'        => $request->balance,
            'daily'          => $request->daily,
            'principal'      => $request->loan_amount,
            'loan_terms'     => $request->loan_terms,
            'savings_balance' => $lastSavings,
            'loan_status'    => 'renewal',
            'status'         => 'unpaid',
            'created_by'     => 'Admin',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        return redirect()->back()->with('success', 'Loan renewed successfully.');
    }

    public function AdminManilaGenerateSOA($loanId)
    {
        // Get loan
        $loan = DB::table('clients_loans')
            ->select(
                'id',
                'client_id',
                'pn_number',
                'release_number',
                'loan_amount',
                'balance',
                'savings_balance',
                'daily',
                'loan_from',
                'loan_to',
                'loan_terms',
            )
            ->where('id', $loanId)
            ->first();

        if (!$loan) {
            return back()->with('error', 'Loan not found.');
        }

        // Get client with area info
        $client = DB::table('clients')
            ->leftJoin('areas', 'clients.area_id', '=', 'areas.id')
            ->where('clients.id', $loan->client_id)
            ->select(
                'clients.*',
                'areas.location_name',
                'areas.areas_name'
            )
            ->first();

        // Get payments
        $payments = DB::table('clients_payments')
            ->where('client_loans_id', $loanId)
            ->where(function ($query) {
                $query->where('is_collected', 1)
                    ->orWhere(function ($q) {
                        $q->where('savings_amount', '>', 0)
                            ->whereNotNull('savings_amount');
                    });
            })
            ->orderBy('due_date', 'asc')
            ->get();


        return view('admin.areas.manila.print.generate_soa', compact(
            'loan',
            'client',
            'payments',
        ));
    }

    public function AdminPrintSummaryLoan($clientId)
    {
        $client = DB::table('clients')
            ->where('id', $clientId)
            ->first();

        if (!$client) {
            return back()->with('error', 'Client not found.');
        }

        $area = DB::table('areas')
            ->where('id', $client->area_id)
            ->first();

        $loans = DB::table('clients_loans')
            ->where('client_id', $clientId)
            ->orderBy('created_at', 'desc')
            ->get();

        $totalDaily = $loans->sum('daily');
        $totalAmount = $loans->sum('loan_amount');
        $newCount = $loans->where('loan_status', 'new')->count();
        $renewalCount = $loans->where('loan_status', 'renewal')->count();

        return view('admin.areas.print.print_summary_loan', compact(
            'loans',
            'client',
            'area',
            'totalDaily',
            'totalAmount',
            'newCount',
            'renewalCount'
        ));
    }

    public function AdminManilaDeleteClient($id)
    {
        $client = Clients::find($id);

        if (!$client) {
            return redirect()->back()->with('error', 'Client not found.');
        }

        DB::transaction(function () use ($id) {
            // Delete related payments
            DB::table('clients_payments')->where('client_id', $id)->delete();

            // Delete related loans
            DB::table('clients_loans')->where('client_id', $id)->delete();

            // Cleanup notifications related to this client
            DB::table('area_notifications')
                ->where('data', 'like', '%"client_id":' . $id . '%')
                ->orWhere('data', 'like', '%"client_id": "' . $id . '"%')
                ->delete();

            // Delete the client
            DB::table('clients')->where('id', $id)->delete();
        });

        return redirect()->back()->with('success', 'Client and all related data deleted successfully.');
    }

    public function AdminManilaBacklogCollections($loanId)
    {
        // Get loan
        $loan = DB::table('clients_loans')
            ->select(
                'id',
                'client_id',
                'pn_number',
                'release_number',
                'loan_amount',
                'balance',
                'savings_balance',
                'daily',
                'loan_from',
                'loan_to',
                'loan_terms',
            )
            ->where('id', $loanId)
            ->first();

        if (!$loan) {
            return back()->with('error', 'Loan not found.');
        }

        // Get client with area info
        $client = DB::table('clients')
            ->leftJoin('areas', 'clients.area_id', '=', 'areas.id')
            ->where('clients.id', $loan->client_id)
            ->select(
                'clients.*',
                'areas.location_name',
                'areas.areas_name'
            )
            ->first();

        // Get payments
        $payments = DB::table('clients_payments')
            ->where('client_loans_id', $loanId)
            ->get()
            ->keyBy('due_date');

        // Generate date list from loan_from to loan_to (term schedule)
        $startDate = \Carbon\Carbon::parse($loan->loan_from);
        $termEndDate = \Carbon\Carbon::parse($loan->loan_to);
        $today = \Carbon\Carbon::now('Asia/Manila')->startOfDay();

        // Find latest payment date beyond termEndDate if any
        $latestPaymentDate = $termEndDate->copy();
        foreach ($payments as $dueDate => $payment) {
            $pDate = \Carbon\Carbon::parse($dueDate)->startOfDay();
            if ($pDate->gt($latestPaymentDate)) {
                $latestPaymentDate = $pDate;
            }
        }

        // Continuous extension:
        // If loan still has remaining balance (> 0), extend up to today (or latest payment date if in future)
        // If loan is fully paid (balance <= 0), extend only up to the latest payment date (or loan_to)
        if ((float)($loan->balance ?? 0) > 0) {
            $maxEndDate = $today->gt($latestPaymentDate) ? $today->copy() : $latestPaymentDate->copy();
            if ($termEndDate->gt($maxEndDate)) {
                $maxEndDate = $termEndDate->copy();
            }
        } else {
            $maxEndDate = $latestPaymentDate->gt($termEndDate) ? $latestPaymentDate->copy() : $termEndDate->copy();
        }

        $dateList = [];
        $tempDate = $startDate->copy();
        while ($tempDate->lte($maxEndDate)) {
            $dateList[] = $tempDate->format('Y-m-d');
            $tempDate->addDay();
        }

        // Include any due_date after loan_to if a payment record exists
        foreach ($payments as $dueDate => $payment) {
            if (!in_array($dueDate, $dateList)) {
                $dateList[] = $dueDate;
            }
        }

        // Sort chronologically
        usort($dateList, function($a, $b) {
            return strcmp($a, $b);
        });

        // Compute grids with pre-generated reference numbers
        $runningPayment = 0;
        $paymentsGrid = [];
        $totalLoanAmount = (float) $loan->loan_amount;
        $dailyRate = (float) ($loan->daily ?? 0);
        $loanTerms = (int) ($loan->loan_terms ?? 100);

        foreach ($dateList as $index => $dateStr) {
            $payment = $payments->get($dateStr) ?? null;
            $collectionVal = ($payment && is_numeric($payment->collection)) ? (float) $payment->collection : 0.0;
            
            $isCollected = ($payment && $payment->is_collected == 1);
            if ($isCollected) {
                $runningPayment += $collectionVal;
            }

            $outstandingBalance = max(0, $totalLoanAmount - $runningPayment);

            $dueDate = \Carbon\Carbon::parse($dateStr)->startOfDay();
            $loanStart = \Carbon\Carbon::parse($loan->loan_from)->startOfDay();
            $days = $dueDate->lessThan($loanStart) ? 0 : $loanStart->diffInDays($dueDate, false) + 1;
            
            // If within term schedule (e.g. 100 days), compute expected balance; otherwise it is 0 (lapsed)
            if ($days <= $loanTerms && $dueDate->lte($termEndDate)) {
                $balanceShouldBe = max(0, $totalLoanAmount - ($days * $dailyRate));
            } else {
                $balanceShouldBe = 0;
            }

            $dailyOd = max(0, $outstandingBalance - $balanceShouldBe);

            // Pre-calculate reference number
            $refNo = $payment ? $payment->reference_number : null;
            if (!$refNo) {
                // Check if any other payment in the same area exists on this date
                $refNo = DB::table('clients_payments')
                    ->where('due_date', $dateStr)
                    ->where('client_area', $client->area_id)
                    ->whereNotNull('reference_number')
                    ->value('reference_number');

                if (!$refNo) {
                    $refNo = 'REF-' . $client->area_id . '-' . str_replace('-', '', $dateStr) . '-' . strtoupper(bin2hex(random_bytes(3)));
                }
            }

            $paymentsGrid[] = (object)[
                'index' => $index + 1,
                'date' => $dateStr,
                'payment_id' => $payment ? $payment->id : null,
                'collection' => $payment ? $payment->collection : null,
                'type' => $payment ? $payment->type : null,
                'savings_amount' => $payment ? $payment->savings_amount : null,
                'is_collected' => $isCollected ? 1 : 0,
                'balance_should_be' => $balanceShouldBe,
                'outstanding_balance' => $outstandingBalance,
                'total_payment' => $runningPayment,
                'daily_od' => $dailyOd,
                'reference_number' => $refNo
            ];
        }

        return view('admin.areas.manila.backlog_collections', compact(
            'loan',
            'client',
            'paymentsGrid'
        ));
    }

    public function AdminGetAreaNextPn($id)
    {
        $details = getAreaPnDetails($id);
        return response()->json($details);
    }

    public function AdminWeeklyCollectionReport(Request $request, $id)
    {
        $area = DB::table('areas')->where('id', $id)->first();
        if (!$area) {
            abort(404, 'Area not found.');
        }

        $areas_name = $area->areas_name ?? 'Unknown Area';
        $location_name = $area->location_name ?? 'Unknown Location';

        $matchedAreaIds = DB::table('areas')
            ->where('location_name', $location_name)
            ->where('areas_name', $areas_name)
            ->pluck('id')
            ->toArray();

        // Determine Date Range
        $fromInput = $request->query('from');
        $toInput = $request->query('to');
        $typeFilter = $request->query('type', 'all');

        if ($fromInput && $toInput) {
            $startDate = \Carbon\Carbon::parse($fromInput, 'Asia/Manila')->startOfDay();
            $endDate = \Carbon\Carbon::parse($toInput, 'Asia/Manila')->endOfDay();
        } else {
            $startDate = \Carbon\Carbon::now('Asia/Manila')->startOfWeek();
            $endDate = \Carbon\Carbon::now('Asia/Manila')->endOfWeek();
        }

        $fromFormatted = $startDate->format('Y-m-d');
        $toFormatted = $endDate->format('Y-m-d');

        // Dates that have payments/collections in this area within range
        $paymentDates = DB::table('clients_payments')
            ->whereIn('client_area', $matchedAreaIds)
            ->whereBetween('due_date', [$fromFormatted, $toFormatted])
            ->distinct()
            ->orderBy('due_date', 'asc')
            ->pluck('due_date')
            ->map(function ($d) {
                return \Carbon\Carbon::parse($d)->format('Y-m-d');
            })
            ->toArray();

        // If no payments recorded in date range, generate days (excluding Sunday)
        if (empty($paymentDates)) {
            $dates = [];
            $curr = $startDate->copy();
            while ($curr->lte($endDate)) {
                if (!$curr->isSunday()) {
                    $dates[] = $curr->format('Y-m-d');
                }
                $curr->addDay();
            }
        } else {
            $dates = $paymentDates;
        }

        // Clients belonging to this area
        $clients = DB::table('clients as c')
            ->whereIn('c.area_id', $matchedAreaIds)
            ->orderBy('c.fullname', 'asc')
            ->get();

        // Also check if other clients had payments under this area in this week
        $clientIdsFromPayments = DB::table('clients_payments')
            ->whereIn('client_area', $matchedAreaIds)
            ->whereBetween('due_date', [$fromFormatted, $toFormatted])
            ->pluck('client_id')
            ->toArray();

        $allClientIds = array_unique(array_merge(
            $clients->pluck('id')->toArray(),
            $clientIdsFromPayments
        ));

        $allClients = DB::table('clients')
            ->whereIn('id', $allClientIds)
            ->orderBy('fullname', 'asc')
            ->get();

        // Client filtering (Single or Multiple specific clients)
        $selectedClientId = $request->query('client_id');
        $selectedClientIds = $request->query('client_ids');

        $filterClientIds = [];
        if (!empty($selectedClientIds)) {
            if (is_array($selectedClientIds)) {
                $filterClientIds = array_map('intval', array_filter($selectedClientIds));
            } else {
                $filterClientIds = array_map('intval', array_filter(explode(',', $selectedClientIds)));
            }
        } elseif (!empty($selectedClientId) && $selectedClientId !== 'all') {
            $filterClientIds = [intval($selectedClientId)];
        }

        if (!empty($filterClientIds)) {
            $filteredClients = $allClients->filter(function ($c) use ($filterClientIds) {
                return in_array((int)$c->id, $filterClientIds);
            });

            if ($filteredClients->count() < count($filterClientIds)) {
                $existingIds = $filteredClients->pluck('id')->map(fn($v) => (int)$v)->toArray();
                $missingIds = array_diff($filterClientIds, $existingIds);
                if (!empty($missingIds)) {
                    $missingClients = DB::table('clients')->whereIn('id', $missingIds)->get();
                    $allClients = $filteredClients->concat($missingClients)->sortBy('fullname')->values();
                } else {
                    $allClients = $filteredClients->values();
                }
            } else {
                $allClients = $filteredClients->values();
            }

            $allClientIds = $allClients->pluck('id')->toArray();
        }

        // Fetch latest active/current loans for these clients
        $loans = DB::table('clients_loans')
            ->whereIn('client_id', $allClientIds)
            ->orderBy('id', 'desc')
            ->get()
            ->groupBy('client_id');

        // Fetch last paid date per loan to detect dates after a loan became fully paid (zero balance)
        $loanLastPaidDates = DB::table('clients_payments')
            ->whereIn('client_id', $allClientIds)
            ->where('collection', '>', 0)
            ->select('client_loans_id', DB::raw('MAX(due_date) as last_paid_date'))
            ->groupBy('client_loans_id')
            ->pluck('last_paid_date', 'client_loans_id');

        // Fetch payments for these clients in the date range
        $payments = DB::table('clients_payments')
            ->whereIn('client_id', $allClientIds)
            ->whereIn('client_area', $matchedAreaIds)
            ->whereBetween('due_date', [$fromFormatted, $toFormatted])
            ->get();

        // Index payments by client_id and due_date (Y-m-d)
        $paymentMap = [];
        $paymentDetailsMap = [];
        $clientLapsedPayments = [];
        foreach ($payments as $p) {
            $dKey = \Carbon\Carbon::parse($p->due_date)->format('Y-m-d');
            $cId = $p->client_id;
            $col = (float)($p->collection ?? 0);

            if (!isset($paymentMap[$cId][$dKey])) {
                $paymentMap[$cId][$dKey] = 0;
            }
            if ($col > 0) {
                $paymentMap[$cId][$dKey] += $col;
            }
            if (!empty($p->is_lapsed)) {
                $clientLapsedPayments[$cId] = true;
            }

            if (!isset($paymentDetailsMap[$cId][$dKey])) {
                $paymentDetailsMap[$cId][$dKey] = [
                    'amount' => $col,
                    'type' => $p->type,
                    'image' => !empty($p->image) ? $p->image : null,
                    'remarks' => !empty($p->remarks) ? $p->remarks : null,
                    'has_record' => true,
                ];
            } else {
                $paymentDetailsMap[$cId][$dKey]['amount'] += $col;
                if (!empty($p->image)) {
                    $paymentDetailsMap[$cId][$dKey]['image'] = $p->image;
                }
                if (!empty($p->remarks)) {
                    $paymentDetailsMap[$cId][$dKey]['remarks'] = $p->remarks;
                }
                if ($p->type === 'NO PAYMENT') {
                    $paymentDetailsMap[$cId][$dKey]['type'] = 'NO PAYMENT';
                }
            }
        }

        // Compute daily totals and client row data
        $dailyTotals = [];
        foreach ($dates as $d) {
            $dailyTotals[$d] = 0;
        }

        $reportRows = [];
        $compareDate = $endDate->copy()->startOfDay();

        foreach ($allClients as $c) {
            $clientLoans = $loans[$c->id] ?? collect();
            // Look for any active loan with positive balance first, otherwise latest loan
            $latestLoan = $clientLoans->first(function ($l) {
                $lStatus = strtolower((string)($l->status ?? ''));
                return (float)($l->balance ?? 0) > 0 && $lStatus !== 'paid' && $lStatus !== 'settled';
            }) ?? $clientLoans->first() ?? null;

            $balance = (float)($latestLoan->balance ?? 0);
            $latestLoanStatus = strtolower((string)($latestLoan->status ?? ''));
            $isLoanPaid = ($latestLoan && ($latestLoanStatus === 'paid' || $latestLoanStatus === 'settled' || $balance <= 0));
            $hasBalance = ($balance > 0 && !$isLoanPaid);
            $loanEnd = !empty($latestLoan->loan_to) ? \Carbon\Carbon::parse($latestLoan->loan_to)->startOfDay() : null;

            $isFullyPaidOnDate = function (string $dateStr) use ($clientLoans, $loanLastPaidDates, $hasBalance): bool {
                if ($clientLoans->isEmpty()) {
                    return false;
                }

                $hasPaidLoanBeforeDate = false;
                foreach ($clientLoans as $loanItem) {
                    $lBal = (float)($loanItem->balance ?? 0);
                    $lStatus = strtolower((string)($loanItem->status ?? ''));
                    $lIsPaid = ($lStatus === 'paid' || $lStatus === 'settled' || $lBal <= 0);
                    $lFrom = !empty($loanItem->loan_from)
                        ? \Carbon\Carbon::parse($loanItem->loan_from)->format('Y-m-d')
                        : null;

                    if (!$lIsPaid) {
                        if ($lFrom === null || $dateStr >= $lFrom) {
                            return false;
                        }
                    } else {
                        $rawLastPaid = $loanLastPaidDates[$loanItem->id] ?? null;
                        $lastPaidStr = $rawLastPaid
                            ? \Carbon\Carbon::parse($rawLastPaid)->format('Y-m-d')
                            : null;

                        if ($lastPaidStr !== null) {
                            if (($lFrom === null || $dateStr >= $lFrom) && $dateStr <= $lastPaidStr) {
                                return false;
                            }
                            if ($dateStr > $lastPaidStr) {
                                $hasPaidLoanBeforeDate = true;
                            }
                        } else {
                            if ($lFrom === null || $dateStr >= $lFrom) {
                                $hasPaidLoanBeforeDate = true;
                            }
                        }
                    }
                }

                return $hasPaidLoanBeforeDate || !$hasBalance;
            };

            $earliestLoanFrom = $clientLoans
                ->pluck('loan_from')
                ->filter()
                ->map(fn($dt) => \Carbon\Carbon::parse($dt)->format('Y-m-d'))
                ->sort()
                ->first();

            $clientStartDate = $earliestLoanFrom
                ?? (!empty($c->created_at) ? \Carbon\Carbon::parse($c->created_at)->timezone('Asia/Manila')->format('Y-m-d') : null);

            $clientPayments = [];
            $clientPaymentDetails = [];
            $totalPaidThisWeek = 0;
            $hasActualNoPayment = false;

            foreach ($dates as $d) {
                $colAmt = $paymentMap[$c->id][$d] ?? null;
                $pDetail = $paymentDetailsMap[$c->id][$d] ?? null;

                if ($colAmt !== null && $colAmt > 0) {
                    $clientPayments[$d] = $colAmt;
                    $clientPaymentDetails[$d] = [
                        'amount' => $colAmt,
                        'type' => $pDetail['type'] ?? 'CASH',
                        'image' => null,
                        'remarks' => null,
                        'is_no_payment' => false,
                        'is_fully_paid' => false,
                        'is_new_client' => false,
                        'has_record' => true,
                    ];
                    $totalPaidThisWeek += $colAmt;
                } else {
                    $isNewClientCell = ($clientStartDate !== null && $d < $clientStartDate);
                    $isFullyPaidCell = !$isNewClientCell && $isFullyPaidOnDate($d);
                    $isNoPaymentCell = !$isNewClientCell && !$isFullyPaidCell;
                    if ($isNoPaymentCell) {
                        $hasActualNoPayment = true;
                    }
                    $clientPayments[$d] = null; // No payment
                    $clientPaymentDetails[$d] = [
                        'amount' => 0,
                        'type' => $isNewClientCell
                            ? 'NEW CLIENT'
                            : ($isFullyPaidCell ? 'FULLY PAID' : ($pDetail['type'] ?? 'NO PAYMENT')),
                        'image' => $isNoPaymentCell ? ($pDetail['image'] ?? null) : null,
                        'remarks' => $isNoPaymentCell ? ($pDetail['remarks'] ?? null) : null,
                        'is_no_payment' => $isNoPaymentCell,
                        'is_fully_paid' => $isFullyPaidCell,
                        'is_new_client' => $isNewClientCell,
                        'has_record' => isset($pDetail),
                    ];
                }
            }

            // Determine if lapsed or active
            $isLapsed = ($hasBalance && $loanEnd && $compareDate->gt($loanEnd)) || (!empty($clientLapsedPayments[$c->id]) && $hasBalance);
            $isActive = (!$isLapsed) && ($hasBalance || $totalPaidThisWeek > 0);

            // Exclude clients who are zero balance / already paid and have no payments this week
            // (Keep them if they made a payment this week OR were explicitly selected in the filter)
            if (empty($filterClientIds) && !$hasBalance && $totalPaidThisWeek <= 0) {
                continue;
            }

            // Filter by type (only apply if specific clients were not manually chosen)
            if (empty($filterClientIds)) {
                if ($typeFilter === 'active' && !$isActive) {
                    continue;
                }
                if ($typeFilter === 'lapsed' && !$isLapsed) {
                    continue;
                }
            }

            // Sum into daily totals only for the filtered clients
            foreach ($dates as $d) {
                if (!empty($clientPayments[$d])) {
                    $dailyTotals[$d] += $clientPayments[$d];
                }
            }

            $displayName = $c->fullname;
            if ($latestLoan && !empty($latestLoan->pn_number) && !str_contains($c->fullname, '(')) {
                $displayName = $c->fullname . ' (' . $latestLoan->pn_number . ')';
            }

            $reportRows[] = (object)[
                'client_id' => $c->id,
                'fullname' => $displayName,
                'from_sa' => (bool) ($c->from_sa ?? false),
                'balance' => $balance,
                'has_balance' => $hasBalance,
                'has_zero_payment' => ($totalPaidThisWeek <= 0),
                'has_actual_no_payment' => $hasActualNoPayment,
                'payments' => $clientPayments,
                'payment_details' => $clientPaymentDetails,
                'total_paid' => $totalPaidThisWeek,
                'is_lapsed' => $isLapsed,
            ];
        }

        // Sort report rows alphabetically by fullname
        usort($reportRows, function ($a, $b) {
            return strcasecmp($a->fullname, $b->fullname);
        });

        // Compute paying client counts per date
        $dailyPayingCounts = [];
        foreach ($dates as $d) {
            $dailyPayingCounts[$d] = 0;
            foreach ($reportRows as $row) {
                if (!empty($row->payments[$d]) && $row->payments[$d] > 0) {
                    $dailyPayingCounts[$d]++;
                }
            }
        }

        $totalPayingClients = 0;
        foreach ($reportRows as $row) {
            if ($row->total_paid > 0) {
                $totalPayingClients++;
            }
        }

        $reportMode = $request->query('mode', 'detailed');
        $grandTotal = array_sum($dailyTotals);

        $selectedClientName = null;
        $selectedClientsCount = 0;
        if (!empty($filterClientIds)) {
            if (count($filterClientIds) === 1) {
                $singleClient = $allClients->first();
                $selectedClientName = $singleClient->fullname ?? null;
            } else {
                $selectedClientsCount = count($allClients);
            }
        }

        return view('admin.areas.print.weekly_collection_report', compact(
            'areas_name',
            'location_name',
            'id',
            'fromFormatted',
            'toFormatted',
            'dates',
            'reportRows',
            'dailyTotals',
            'dailyPayingCounts',
            'totalPayingClients',
            'grandTotal',
            'typeFilter',
            'reportMode',
            'selectedClientId',
            'selectedClientIds',
            'selectedClientName',
            'selectedClientsCount'
        ));
    }
}
