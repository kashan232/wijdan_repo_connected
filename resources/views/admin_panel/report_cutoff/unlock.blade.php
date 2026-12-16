@extends('admin_panel.layout.app')

@section('content')
<style>
    .rc-unlock-wrap { max-width: 440px; margin: 60px auto; padding: 0 16px; }
    .rc-unlock-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08); overflow: hidden; }
    .rc-unlock-head { background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%); color: #fff; padding: 22px 24px; }
    .rc-unlock-head h5 { margin: 0; font-weight: 700; font-size: 1.1rem; color: #fff; }
    .rc-unlock-head p { margin: 6px 0 0; font-size: 0.84rem; color: #cbd5e1; }
    .rc-unlock-body { padding: 24px; }
    .rc-unlock-input { width: 100%; padding: 11px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 0.95rem; }
    .rc-unlock-input:focus { outline: none; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12); }
    .rc-unlock-btn { width: 100%; margin-top: 16px; background: #2563eb; color: #fff; border: none; padding: 11px; border-radius: 8px; font-weight: 600; font-size: 0.95rem; cursor: pointer; }
    .rc-unlock-btn:hover { background: #1d4ed8; }
</style>

<div class="rc-unlock-wrap">
    <div class="rc-unlock-card">
        <div class="rc-unlock-head">
            <h5>Dynamic Report Cutoff</h5>
            <p>Access karne ke liye apna Super Admin login password enter karein.</p>
        </div>
        <div class="rc-unlock-body">
            @if(session('success'))
                <div class="alert alert-success mb-3">{{ session('success') }}</div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger mb-3">{{ $errors->first() }}</div>
            @endif

            <form action="{{ route('report.cutoff.verify') }}" method="POST">
                @csrf
                <label class="form-label fw-semibold" style="font-size: 0.85rem; color: #334155;">Your Login Password</label>
                <input type="password" name="password" class="rc-unlock-input" required autofocus placeholder="Enter your account password">
                <button type="submit" class="rc-unlock-btn">Unlock &amp; Open</button>
            </form>
        </div>
    </div>
</div>
@endsection
