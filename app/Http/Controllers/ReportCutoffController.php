<?php

namespace App\Http\Controllers;

use App\Services\PeriodClosing\ReportCutoff;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class ReportCutoffController extends Controller
{
    public function unlockForm()
    {
        return view('admin_panel.report_cutoff.unlock');
    }

    public function verifyPassword(Request $request)
    {
        $request->validate([
            'password' => 'required|string',
        ]);

        if (!Hash::check($request->password, Auth::user()->password)) {
            return back()->withErrors(['password' => 'Aapka login password galat hai.']);
        }

        $request->session()->put('report_cutoff_unlocked', true);

        return redirect()->route('report.cutoff.index');
    }

    public function lock(Request $request)
    {
        $request->session()->forget('report_cutoff_unlocked');

        return redirect()->route('report.cutoff.unlock')
            ->with('success', 'Dynamic Report Cutoff page lock ho gaya hai.');
    }

    public function index(Request $request)
    {
        if (!$request->session()->get('report_cutoff_unlocked')) {
            return redirect()->route('report.cutoff.unlock');
        }

        $reportCutoff = ReportCutoff::getSettings();
        $availableReports = ReportCutoff::REPORTS;

        return view('admin_panel.report_cutoff.index', compact('reportCutoff', 'availableReports'));
    }

    public function save(Request $request)
    {
        if (!$request->session()->get('report_cutoff_unlocked')) {
            return redirect()->route('report.cutoff.unlock');
        }

        $validKeys = array_keys(ReportCutoff::REPORTS);

        $request->validate([
            'cutoff_end_date' => 'nullable|date',
            'enabled_reports' => 'nullable|array',
            'enabled_reports.*' => 'in:' . implode(',', $validKeys),
            'is_active' => 'nullable|boolean',
        ]);

        $cutoff = ReportCutoff::getSettings();
        $cutoff->update([
            'cutoff_end_date' => $request->cutoff_end_date ?: null,
            'enabled_reports' => $request->input('enabled_reports', []),
            'is_active' => $request->boolean('is_active'),
            'updated_by' => Auth::id(),
        ]);

        ReportCutoff::clearCache();

        return back()->with('success', 'Dynamic Report Cutoff settings save ho gayi hain.');
    }
}
