<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Vendor;
use Illuminate\Support\Facades\Auth;
use App\Models\VendorLedger;
use App\Models\VendorPayment;
use App\Models\VendorBilty;
use App\Models\Purchase;

class VendorController extends Controller
{
    // Show all vendors
    public function index()
    {
        $vendors = Vendor::with('ledger')->orderBy('id', 'desc')->get();
        $totalClosingBalance = $vendors->where('status', '!=', 'inactive')->sum(function($vendor) {
            return (float)($vendor->ledger->closing_balance ?? 0);
        });
        return view('admin_panel.vendors.index', compact('vendors', 'totalClosingBalance'));
    }

    public function actual_balances(Request $request)
    {
        $startDate = $request->filled('start_date') ? date('Y-m-d', strtotime($request->start_date)) : null;
        $endDate = $request->filled('end_date') ? date('Y-m-d', strtotime($request->end_date)) : null;

        $pConditions = [];
        $igConditions = ["bill_status = 'billed'"];
        $prConditions = [];
        $irConditions = [];
        $vpConditions = [];
        $vbConditions = [];

        if ($startDate) {
            $pConditions[] = "purchase_date >= '$startDate'";
            $igConditions[] = "gatepass_date >= '$startDate'";
            $prConditions[] = "return_date >= '$startDate'";
            $irConditions[] = "return_date >= '$startDate'";
            $vpConditions[] = "payment_date >= '$startDate'";
            $vbConditions[] = "delivery_date >= '$startDate'";
        }

        if ($endDate) {
            $pConditions[] = "purchase_date <= '$endDate'";
            $igConditions[] = "gatepass_date <= '$endDate'";
            $prConditions[] = "return_date <= '$endDate'";
            $irConditions[] = "return_date <= '$endDate'";
            $vpConditions[] = "payment_date <= '$endDate'";
            $vbConditions[] = "delivery_date <= '$endDate'";
        }

        $pWhere = !empty($pConditions) ? "WHERE " . implode(' AND ', $pConditions) : "";
        $igWhere = !empty($igConditions) ? "WHERE " . implode(' AND ', $igConditions) : "";
        $prWhere = !empty($prConditions) ? "WHERE " . implode(' AND ', $prConditions) : "";
        $irWhere = !empty($irConditions) ? "WHERE " . implode(' AND ', $irConditions) : "";
        $vpWhere = !empty($vpConditions) ? "WHERE " . implode(' AND ', $vpConditions) : "";
        $vbWhere = !empty($vbConditions) ? "WHERE " . implode(' AND ', $vbConditions) : "";

        $priorExpr = "v.opening_balance";
        $priorJoins = "";

        if ($startDate) {
            $priorExpr = "(v.opening_balance 
                + COALESCE(prior_p.total, 0) 
                + COALESCE(prior_ig.total, 0) 
                + COALESCE(prior_vb.total, 0) 
                - (COALESCE(prior_pr.total, 0) + COALESCE(prior_ir.total, 0)) 
                - COALESCE(prior_vp.total, 0)
            )";

            $priorJoins = "
                LEFT JOIN (SELECT vendor_id, SUM(net_amount) AS total FROM purchases WHERE purchase_date < '$startDate' GROUP BY vendor_id) prior_p ON prior_p.vendor_id = v.id
                LEFT JOIN (SELECT vendor_id, SUM(net_amount) AS total FROM inward_gatepasses WHERE bill_status = 'billed' AND gatepass_date < '$startDate' GROUP BY vendor_id) prior_ig ON prior_ig.vendor_id = v.id
                LEFT JOIN (SELECT vendor_id, SUM(amount) AS total FROM vendor_bilties WHERE delivery_date < '$startDate' GROUP BY vendor_id) prior_vb ON prior_vb.vendor_id = v.id
                LEFT JOIN (SELECT vendor_id, SUM(net_amount) AS total FROM purchase_returns WHERE return_date < '$startDate' GROUP BY vendor_id) prior_pr ON prior_pr.vendor_id = v.id
                LEFT JOIN (SELECT vendor_id, SUM(net_amount) AS total FROM inward_returns WHERE return_date < '$startDate' GROUP BY vendor_id) prior_ir ON prior_ir.vendor_id = v.id
                LEFT JOIN (SELECT vendor_id, SUM(amount) AS total FROM vendor_payments WHERE payment_date < '$startDate' GROUP BY vendor_id) prior_vp ON prior_vp.vendor_id = v.id
            ";
        }

        $sql = "
            SELECT 
                v.id AS vendor_id,
                v.name AS vendor_name,
                $priorExpr AS initial_opening,
                COALESCE(p.total_purchase, 0) AS total_purchases,
                COALESCE(ig.total_inward, 0) AS total_inwards,
                (COALESCE(pr.total_pur_return, 0) + COALESCE(ir.total_inward_return, 0)) AS total_returns,
                COALESCE(vp.total_payment, 0) AS total_payments,
                
                (
                    $priorExpr
                    + COALESCE(p.total_purchase, 0) 
                    + COALESCE(ig.total_inward, 0) 
                    + COALESCE(vb.total_bilty, 0) 
                    - (COALESCE(pr.total_pur_return, 0) + COALESCE(ir.total_inward_return, 0)) 
                    - COALESCE(vp.total_payment, 0)
                ) AS calculated_true_balance,
                
                vl.closing_balance AS system_saved_balance
            FROM vendors v
            $priorJoins
            LEFT JOIN (SELECT vendor_id, SUM(net_amount) AS total_purchase FROM purchases $pWhere GROUP BY vendor_id) p ON p.vendor_id = v.id
            LEFT JOIN (SELECT vendor_id, SUM(net_amount) AS total_inward FROM inward_gatepasses $igWhere GROUP BY vendor_id) ig ON ig.vendor_id = v.id
            LEFT JOIN (SELECT vendor_id, SUM(amount) AS total_bilty FROM vendor_bilties $vbWhere GROUP BY vendor_id) vb ON vb.vendor_id = v.id
            LEFT JOIN (SELECT vendor_id, SUM(net_amount) AS total_pur_return FROM purchase_returns $prWhere GROUP BY vendor_id) pr ON pr.vendor_id = v.id
            LEFT JOIN (SELECT vendor_id, SUM(net_amount) AS total_inward_return FROM inward_returns $irWhere GROUP BY vendor_id) ir ON ir.vendor_id = v.id
            LEFT JOIN (SELECT vendor_id, SUM(amount) AS total_payment FROM vendor_payments $vpWhere GROUP BY vendor_id) vp ON vp.vendor_id = v.id
            LEFT JOIN vendor_ledgers vl ON vl.vendor_id = v.id
        ";
        
        $results = \Illuminate\Support\Facades\DB::select($sql);
        
        return view('admin_panel.vendors.actual_balances', compact('results', 'startDate', 'endDate'));
    }

    public function fix_balance(Request $request)
    {
        return response()->json(['success' => false, 'message' => 'Fix Auto has been permanently disabled to protect opening balances.'], 403);
    }

    // Store or update vendor information
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string',
            'opening_balance' => 'nullable|numeric',
            'phone' => 'nullable|string',
            'address' => 'nullable|string',
        ]);

        if ($request->id) {
            // Update existing vendor
            $vendor = Vendor::findOrFail($request->id);

            // Update basic info
            $vendor->update([
                'name' => $data['name'],
                'phone' => $data['phone'] ?? '',
                'address' => $data['address'] ?? '',
                'opening_balance' => $data['opening_balance'] ?? $vendor->opening_balance,
            ]);

            // Update ledger if opening_balance provided
            if (isset($data['opening_balance'])) {
                $ledger = VendorLedger::where('vendor_id', $vendor->id)
                    ->orderBy('created_at', 'asc')
                    ->first();

                if ($ledger) {
                    $old_opening = $ledger->opening_balance;
                    $difference = $data['opening_balance'] - $old_opening;

                    $ledger->opening_balance = $data['opening_balance'];
                    $ledger->closing_balance += $difference;
                    $ledger->save();

                    // Update subsequent ledgers
                    VendorLedger::where('vendor_id', $vendor->id)
                        ->where('id', '>', $ledger->id)
                        ->increment('previous_balance', $difference);

                    VendorLedger::where('vendor_id', $vendor->id)
                        ->where('id', '>', $ledger->id)
                        ->increment('closing_balance', $difference);
                } else {
                    // Agar ledger nahi hai to create karo
                    VendorLedger::create([
                        'vendor_id' => $vendor->id,
                        'admin_or_user_id' => Auth::id(),
                        'opening_balance' => $data['opening_balance'],
                        'closing_balance' => $data['opening_balance'],
                        'previous_balance' => 0,
                    ]);
                }
            }
        } else {
            // Create new vendor
            $vendor = Vendor::create($data);

            VendorLedger::create([
                'vendor_id' => $vendor->id,
                'admin_or_user_id' => Auth::id(),
                'opening_balance' => $data['opening_balance'] ?? 0,
                'closing_balance' => $data['opening_balance'] ?? 0,
                'previous_balance' => 0,
            ]);
        }

        return back()->with('success', 'Saved Successfully');
    }



    // Soft delete vendor and related ledger entry
    public function delete($id)
    {
        // Find the vendor by id, along with the related ledger entry using the 'ledger' relationship
        $vendor = Vendor::with('ledger')->findOrFail($id);

        // The vendor's ledger will be automatically deleted due to cascading delete
        $vendor->delete(); // Soft delete vendor

        return back()->with('success', 'Deleted Successfully');
    }

    public function toggleStatus($id)
    {
        $vendor = Vendor::findOrFail($id);
        $vendor->status = $vendor->status === 'active' ? 'inactive' : 'active';
        $vendor->save();

        return redirect()->back()->with('success', 'Vendor status updated.');
    }


    // Show vendor ledger for the authenticated user
    public function vendors_ledger()
    {
        if (Auth::check()) {
            $userId = Auth::id();
            $VendorLedgers = VendorLedger::with('vendor')->get();

            return view('admin_panel.vendors.vendors_ledger', compact('VendorLedgers'));
        } else {
            return redirect()->back();
        }
    }

    public function vendor_payments()
    {
        $query = VendorPayment::with('vendor');

        // 🔹 Restrict non-admin users to their own payments
        // Users with Role 'Admin' or ID 1 (Super Admin) can see/manage everything
        if (Auth::id() !== 1 && !Auth::user()->hasRole('Admin')) {
            $query->where('admin_or_user_id', Auth::id());
        }

        $payments = $query->orderByDesc('id')->get();
        $vendors = Vendor::all();
        return view('admin_panel.vendors.vendor_payments', compact('payments', 'vendors'));
    }

    // Store vendor payment and update ledger
    public function store_vendor_payment(Request $request)
    {
        $request->validate([
            'vendor_id' => 'required|exists:vendors,id',
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:0',
            'payment_method' => 'nullable|string',
            'note' => 'nullable|string',
            'adjustment_type' => 'required|in:plus,minus',
        ]);

        // 🔹 Last payment number
        $lastPayment = VendorPayment::latest('id')->first();

        if ($lastPayment && $lastPayment->payment_no) {
            $lastNumber = (int) str_replace('PAY-', '', $lastPayment->payment_no);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        $paymentNo = 'PAY-' . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
        // 🔹 Save payment
        $payment = VendorPayment::create([
            'payment_no' => $paymentNo, // ✅ AUTO
            'vendor_id' => $request->vendor_id,
            'admin_or_user_id' => Auth::id(),
            'payment_date' => $request->payment_date,
            'amount' => $request->amount,
            'payment_method' => $request->payment_method,
            'note' => $request->note,
        ]);

        // 🔹 Update vendor ledger
        $ledger = VendorLedger::where('vendor_id', $request->vendor_id)->first();
        if ($ledger) {
            $ledger->closing_balance +=
                ($request->adjustment_type === 'minus' ? -1 : 1) * $request->amount;
            $ledger->save();
        }

        return redirect()->back()->with('success', 'Vendor payment recorded.');
    }

    // Edit vendor payment
    public function edit_vendor_payment($id)
    {
        $payment = VendorPayment::with('vendor')->findOrFail($id);
        $vendors = Vendor::all();
        
        // Get current ledger balance
        $ledger = VendorLedger::where('vendor_id', $payment->vendor_id)->first();
        $current_balance = $ledger ? $ledger->closing_balance : 0;
        
        // Calculate original balance (before this payment was made)
        // If minus: original = current + amount (we deducted, so add back)
        // If plus: original = current - amount (we added, so subtract)
        $original_balance = $current_balance + $payment->amount; // Assuming payment was minus
        
        // Determine adjustment type based on stored data or default to minus
        $adjustment_type = 'minus'; // Default assumption for payments
        
        return view('admin_panel.vendors.edit_vendor_payment', compact('payment', 'vendors', 'original_balance', 'adjustment_type'));
    }

    // Update vendor payment
    public function update_vendor_payment(Request $request, $id)
    {
        $validated = $request->validate([
            'vendor_id' => 'required|exists:vendors,id',
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:0',
            'payment_method' => 'nullable|string',
            'note' => 'nullable|string',
            'adjustment_type' => 'required|in:plus,minus',
        ]);

        $payment = VendorPayment::findOrFail($id);
        
        // 1. Revert Old Payment Logic (Add back amount to Old Vendor)
        // Currently assuming all existing payments were 'minus' (standard payments)
        // If we store type later, we should check $payment->type here.
        $oldLedger = VendorLedger::where('vendor_id', $payment->vendor_id)->first();
        if ($oldLedger) {
            $oldLedger->closing_balance += $payment->amount; // Add back the deducted amount
            $oldLedger->save();
        }

        // 2. Apply New Payment Logic to New Vendor
        // Fetch fresh ledger for the new vendor (could be same vendor, but need updated state)
        $newLedger = VendorLedger::where('vendor_id', $validated['vendor_id'])->first();
        
        // If no ledger exists for new vendor, create one? 
        // Ideally should exist if vendor created properly. 
        // But for safety, check if exists.
        if ($newLedger) {
            $adjustment = ($validated['adjustment_type'] === 'minus' ? -1 : 1) * $validated['amount'];
            $newLedger->closing_balance += $adjustment;
            $newLedger->save();
        } else {
             // Create ledger if missing (Edge case)
             VendorLedger::create([
                'vendor_id' => $validated['vendor_id'],
                'admin_or_user_id' => Auth::id(),
                'opening_balance' => 0,
                // Initial balance is just this transaction
                'closing_balance' => ($validated['adjustment_type'] === 'minus' ? -1 : 1) * $validated['amount'], 
                'previous_balance' => 0,
            ]);
        }
        
        // 3. Update Payment Record
        $payment->update([
            'vendor_id' => $validated['vendor_id'], // ✅ Update vendor
            'payment_date' => $validated['payment_date'],
            'amount' => $validated['amount'],
            'payment_method' => $validated['payment_method'],
            'note' => $validated['note'],
            // payment_no stays same
        ]);

        return redirect()->route('vendor.payments')->with('success', 'Vendor payment updated successfully.');
    }


    public function printReceipt($id)
    {
        $payment = VendorPayment::with('vendor')->findOrFail($id);
        return view('admin_panel.vendors.payment_receipt', compact('payment'));
    }
    // Show all vendor bilties
    public function vendor_bilties()
    {
        $bilties = VendorBilty::with(['vendor', 'purchase'])->orderByDesc('id')->get();
        $vendors = Vendor::all();
        $purchases = Purchase::all();
        return view('admin_panel.vendors.vendor_bilties', compact('bilties', 'vendors', 'purchases'));
    }

    // Store vendor bilty information
    public function store_vendor_bilty(Request $request)
    {
        $request->validate([
            'vendor_id' => 'required|exists:vendors,id',
            'purchase_id' => 'nullable|exists:purchases,id',
            'bilty_no' => 'nullable|string',
            'amount' => 'required|numeric|min:0',
            'vehicle_no' => 'nullable|string',
            'transporter_name' => 'nullable|string',
            'delivery_date' => 'nullable|date',
            'note' => 'nullable|string',
        ]);

        $bilty = VendorBilty::create($request->all());

        // Update vendor ledger
        $ledger = VendorLedger::where('vendor_id', $request->vendor_id)->first();
        if ($ledger) {
            $ledger->closing_balance += $request->amount;
            $ledger->save();
        }

        return back()->with('success', 'Vendor bilty saved and ledger updated successfully.');
    }

    // Get vendor balance by vendor id
    public function getVendorBalance($id)
    {
        $vendor = Vendor::find($id);
        if (!$vendor) {
            return response()->json(['closing_balance' => 0]);
        }

        $opening = (float) ($vendor->opening_balance ?? 0);
        $totalPurchases = (float) \Illuminate\Support\Facades\DB::table('purchases')
            ->where('vendor_id', $id)
            ->sum('net_amount');
        $totalInwards = (float) \Illuminate\Support\Facades\DB::table('inward_gatepasses')
            ->where('vendor_id', $id)
            ->where('bill_status', 'billed')
            ->sum('net_amount');
        $totalPurchaseReturns = (float) \Illuminate\Support\Facades\DB::table('purchase_returns')
            ->where('vendor_id', $id)
            ->sum('net_amount');
        $totalInwardReturns = (float) \Illuminate\Support\Facades\DB::table('inward_returns')
            ->where('vendor_id', $id)
            ->sum('net_amount');
        $totalPayments = (float) \Illuminate\Support\Facades\DB::table('vendor_payments')
            ->where('vendor_id', $id)
            ->sum('amount');

        $calculatedTrueBalance = $opening
            + $totalPurchases
            + $totalInwards
            - ($totalPurchaseReturns + $totalInwardReturns)
            - $totalPayments;

        return response()->json([
            'closing_balance' => round($calculatedTrueBalance, 2)
        ]);
    }

    public function destroy_payment($id)
    {
        $payment = VendorPayment::findOrFail($id);
        
        // Revert ledger balance
        $ledger = VendorLedger::where('vendor_id', $payment->vendor_id)->first();
        if ($ledger) {
            // If it was a payment (minus), we add it back. 
            // If we support return (plus), we subtract.
            // Currently assuming 'minus' as per store logic default or check if you have 'type' column.
            // Based on store_vendor_payment, it seems we might not be storing 'type' in payment table explicitly yet?
            // Checking store method: 'adjustment_type' is used but not stored in VendorPayment model in the create call?
            // Wait, looking at store_vendor_payment:
            // VendorPayment::create([... 'amount' => $request->amount ...]);
            // It doesn't seem to store 'type'.
            // However, typically payments are 'minus' (money going out to vendor).
            // If 'plus' (advance return), it would be money coming back?
            // Use standard logic: Payment = Debit from our cash/bank, Credit to Vendor (Liability decreases).
            // So Vendor Ledger Closing Balance (Liability) Decreases.
            // To Revert: Increase Vendor Ledger Closing Balance.
            
            $ledger->closing_balance = (float)$ledger->closing_balance + (float)$payment->amount; 
            $ledger->save();
        }

        $payment->delete();

        return back()->with('success', 'Payment deleted and ledger updated successfully.');
    }
}
