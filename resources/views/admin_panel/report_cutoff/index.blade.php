@extends('admin_panel.layout.app')

@section('content')
<style>
    .rc-wrapper { max-width: 1040px; margin: 20px auto; padding: 0 16px; }
    .rc-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06); overflow: hidden; }
    .rc-header { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #fff; padding: 18px 24px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; }
    .rc-header-actions { display: flex; align-items: center; }
    .rc-header-actions > * + * { margin-left: 10px; }
    .rc-header h4 { margin: 0; font-size: 1.08rem; font-weight: 700; color: #fff; }
    .rc-header p { margin: 2px 0 0; font-size: 0.78rem; color: #cbd5e1; }
    .rc-status-pill { padding: 4px 12px; border-radius: 999px; font-size: 0.72rem; font-weight: 600; }
    .rc-status-active { background: rgba(16, 185, 129, 0.2); color: #6ee7b7; border: 1px solid rgba(16, 185, 129, 0.4); }
    .rc-status-inactive { background: rgba(148, 163, 184, 0.2); color: #cbd5e1; border: 1px solid rgba(148, 163, 184, 0.35); }
    .rc-body { padding: 24px; }
    .rc-top-panel { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px 20px; margin-bottom: 20px; display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; align-items: center; }
    .rc-label { display: block; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #475569; margin-bottom: 5px; }
    .rc-date-input { width: 100%; padding: 7px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.88rem; color: #0f172a; background: #fff; }
    .rc-date-input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12); }
    .rc-hint { display: block; margin-top: 4px; font-size: 0.74rem; color: #64748b; }
    .rc-switch-box { display: flex; align-items: center; gap: 10px; background: #fff; border: 1px solid #e2e8f0; padding: 9px 14px; border-radius: 8px; }
    .rc-switch-box input[type="checkbox"] { width: 18px; height: 18px; accent-color: #16a34a; cursor: pointer; }
    .rc-switch-box label { margin: 0; font-weight: 600; font-size: 0.88rem; color: #0f172a; cursor: pointer; }
    .rc-reports-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; margin-bottom: 20px; }
    @media (max-width: 768px) { .rc-reports-grid { grid-template-columns: 1fr; } }
    .rc-report-item { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; cursor: pointer; transition: all 0.15s ease; margin: 0; }
    .rc-report-item:hover { border-color: #93c5fd; background: #f8fafc; }
    .rc-report-item input[type="checkbox"] { width: 16px; height: 16px; accent-color: #2563eb; cursor: pointer; flex-shrink: 0; }
    .rc-report-title { font-weight: 600; font-size: 0.84rem; color: #1e293b; line-height: 1.2; }
    .rc-report-url { font-size: 0.7rem; color: #64748b; font-family: monospace; margin-top: 2px; }
    .rc-footer { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; padding-top: 16px; border-top: 1px solid #e2e8f0; }
    .rc-btn-save { background: #2563eb; color: #fff; border: none; padding: 9px 20px; border-radius: 8px; font-weight: 600; font-size: 0.88rem; cursor: pointer; }
    .rc-btn-save:hover { background: #1d4ed8; }
    .rc-btn-lock { background: rgba(239, 68, 68, 0.15); color: #fecaca; border: 1px solid rgba(239, 68, 68, 0.4); padding: 5px 12px; border-radius: 7px; font-size: 0.78rem; font-weight: 600; cursor: pointer; }
    .rc-btn-lock:hover { background: rgba(239, 68, 68, 0.3); color: #fff; }
</style>

<div class="rc-wrapper">
    @if(session('success'))
        <div class="alert alert-success mb-2 py-2 px-3" style="font-size: 0.88rem;">
            {{ session('success') }}
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger mb-3">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="rc-card">
        <div class="rc-header">
            <div>
                <h4>Dynamic Report Cutoff</h4>
                <p>Selected reports mein End Date tak ka data hide ho jayega (period_viewer ko phir bhi sara data show hoga).</p>
            </div>
            <div class="rc-header-actions">
                <span class="rc-status-pill {{ $reportCutoff->is_active ? 'rc-status-active' : 'rc-status-inactive' }}">
                    {{ $reportCutoff->is_active ? 'ACTIVE' : 'INACTIVE' }}
                </span>
                <form action="{{ route('report.cutoff.lock') }}" method="POST" style="margin:0;">
                    @csrf
                    <button type="submit" class="rc-btn-lock">Lock Page</button>
                </form>
            </div>
        </div>

        <div class="rc-body">
            <form action="{{ route('report.cutoff.save') }}" method="POST">
                @csrf

                <div class="rc-top-panel">
                    <div>
                        <label class="rc-label" for="cutoff_end_date">Common End Date (Cutoff Date)</label>
                        <input type="date" id="cutoff_end_date" name="cutoff_end_date" class="rc-date-input"
                               value="{{ old('cutoff_end_date', $reportCutoff->cutoff_end_date?->format('Y-m-d')) }}">
                        <span class="rc-hint">Is date aur is se pehle ka sara data selected reports se hide hoga.</span>
                    </div>

                    <div>
                        <span class="rc-label">Cutoff Status</span>
                        <div class="rc-switch-box">
                            <input type="checkbox" id="cutoff_is_active" name="is_active" value="1"
                                   {{ old('is_active', $reportCutoff->is_active) ? 'checked' : '' }}>
                            <label for="cutoff_is_active">Enable Report Cutoff</label>
                        </div>
                    </div>
                </div>

                <span class="rc-label">Select Reports to Hide Data</span>
                <div class="rc-reports-grid">
                    @php
                        $selectedReports = old('enabled_reports', $reportCutoff->enabled_reports ?? []);
                    @endphp
                    @foreach($availableReports as $key => $label)
                        @php
                            $parts = explode(' (', rtrim($label, ')'), 2);
                            $title = $parts[0] ?? $label;
                            $url = $parts[1] ?? '';
                        @endphp
                        <label class="rc-report-item" for="report_{{ $key }}">
                            <input type="checkbox"
                                   name="enabled_reports[]"
                                   value="{{ $key }}"
                                   id="report_{{ $key }}"
                                   {{ in_array($key, $selectedReports, true) ? 'checked' : '' }}>
                            <div>
                                <div class="rc-report-title">{{ $title }}</div>
                                @if($url)
                                    <div class="rc-report-url">{{ $url }}</div>
                                @endif
                            </div>
                        </label>
                    @endforeach
                </div>

                <div class="rc-footer">
                    <span class="rc-hint">Note: Records database se delete nahi hote, sirf normal users ke liye hide hote hain.</span>
                    <button type="submit" class="rc-btn-save">Save Cutoff Settings</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
