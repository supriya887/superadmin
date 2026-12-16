@extends('superadmin.layouts.crm')

@section('content')
<main class="content">

@php
    $preview = $preview ?? null;
    $hasPreview = is_array($preview) && !empty($preview['import_token']);
    $requiredFields = collect($preview['fields'] ?? [])->where('required', true)->values();
    $optionalFields = collect($preview['fields'] ?? [])->where('required', false)->values();
@endphp

<style>
.lu-wrap{max-width:720px;margin:0 auto;width:100%;box-sizing:border-box}
.lu-steps{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px}
.lu-step{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:#f8fafc;border:1px solid #e2e8f0;font-size:12.5px;font-weight:600;color:#64748b}
.lu-step.on{background:#e0f2fe;border-color:#bae6fd;color:#0369a1}
.lu-step b{width:18px;height:18px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:11px;background:#cbd5e1;color:#fff}
.lu-step.on b{background:#0284c7}
.lu-card{background:#fff;border:1px solid #edf2f7;border-radius:12px;padding:16px;margin-bottom:12px;box-sizing:border-box}
.lu-card h3{margin:0 0 6px;font-size:15px;color:#0f172a}
.lu-card p{margin:0 0 12px;font-size:12.5px;color:#64748b;line-height:1.45}
.lu-row{display:grid;grid-template-columns:140px 1fr;gap:8px 12px;align-items:center;margin-bottom:8px}
.lu-row label{font-size:13px;font-weight:600;color:#334155}
.lu-row select,.lu-opt select{width:100%;border:1px solid #e2e8f0;border-radius:8px;padding:8px 10px;font-size:13px;background:#fff;box-sizing:border-box}
.lu-opt{display:grid;grid-template-columns:1fr 1fr;gap:10px}
.lu-opt label{display:block;font-size:12px;font-weight:600;color:#475569;margin-bottom:4px}
.lu-actions{display:flex;gap:8px;justify-content:flex-end;flex-wrap:wrap;margin-top:4px}
.lu-actions a{display:inline-flex;align-items:center;padding:9px 14px;border:1px solid #e2e8f0;border-radius:8px;background:#fff;color:#334155;text-decoration:none;font-size:13px;font-weight:600}
.lu-actions .submit-btn{min-width:140px}
.lu-preview{overflow-x:auto;-webkit-overflow-scrolling:touch;border:1px solid #e2e8f0;border-radius:8px;margin-top:8px}
.lu-preview table{width:100%;min-width:480px;border-collapse:collapse;font-size:12px}
.lu-preview th,.lu-preview td{padding:6px 8px;border-bottom:1px solid #f1f5f9;white-space:nowrap;color:#475569;text-align:left}
.lu-preview thead{background:#f8fafc}
.lu-home .upload-lead-card{width:100%!important;max-width:none!important;padding:20px 16px}
details.lu-more{border-top:1px solid #f1f5f9;padding-top:10px;margin-top:4px}
details.lu-more summary{cursor:pointer;font-size:13px;font-weight:600;color:#0369a1;list-style:none}
details.lu-more summary::-webkit-details-marker{display:none}
.lu-err{margin-bottom:12px;background:#fff;border:1px solid #fed7aa;border-radius:10px;overflow:hidden}
.lu-err .top{padding:12px 14px;background:#fff7ed;display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap}
.lu-err .body{max-height:220px;overflow:auto}
.lu-err table{width:100%;min-width:420px;border-collapse:collapse;font-size:12.5px}
.lu-err th,.lu-err td{padding:8px 12px;border-bottom:1px solid #f1f5f9;text-align:left}
@media(max-width:700px){
  .lu-row{grid-template-columns:1fr}
  .lu-opt{grid-template-columns:1fr}
  .lu-actions{flex-direction:column}
  .lu-actions a,.lu-actions .submit-btn{width:100%;justify-content:center;min-width:0}
  .page-header .crm-actions{width:100%;display:flex;flex-wrap:wrap;gap:8px}
  .page-header .crm-actions a{flex:1 1 auto;justify-content:center}
}
</style>

<div class="lu-wrap">

<div class="page-header">
    <div>
        <div class="breadcrumb welcome-text">
            <p>
                <a href="{{ route('crm.dashboard') }}">Dashboard</a>
                <span>/</span>
                <a href="{{ route('crm.leads') }}">Leads</a>
                <span>/</span>
                Upload
            </p>
        </div>
        <h2>{{ $hasPreview ? 'Match Columns' : 'Upload Leads' }}</h2>
    </div>
    <div class="crm-actions">
        <a href="{{ route('crm.leads.uploads.sample') }}" class="crm-action-btn active">
            <i data-lucide="download"></i>
            <span>Sample CSV</span>
        </a>
        <a href="{{ $hasPreview ? route('crm.leads.uploads', ['reset' => 1]) : route('crm.leads') }}" class="back-btn">
            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M19 12H5" /><path d="M12 19l-7-7 7-7" />
            </svg>
            <span>Back</span>
        </a>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger">{{ $errors->first() }}</div>
@endif

@if(session('import_errors') && count(session('import_errors')) > 0)
<div class="lu-err">
    <div class="top">
        <strong style="color:#9a3412;font-size:13px;">Skipped {{ count(session('import_errors')) }} row(s)</strong>
        @if(session('success_count') !== null)
            <span style="font-size:12px;color:#15803d;font-weight:600;">{{ session('success_count') }} imported</span>
        @endif
    </div>
    <div class="body">
        <table>
            <thead>
                <tr style="background:#f8fafc;color:#64748b">
                    <th>Row</th><th>Lead</th><th>Reason</th>
                </tr>
            </thead>
            <tbody>
                @foreach(session('import_errors') as $err)
                    <tr>
                        <td>{{ is_array($err) ? ($err['row'] ?? '—') : '—' }}</td>
                        <td>{{ is_array($err) ? ($err['lead'] ?? '—') : '—' }}</td>
                        <td style="color:#b91c1c">{{ is_array($err) ? ($err['reason'] ?? $err) : $err }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="lu-steps">
    <span class="lu-step {{ !$hasPreview ? 'on' : '' }}"><b>1</b> Upload</span>
    <span class="lu-step {{ $hasPreview ? 'on' : '' }}"><b>2</b> Match</span>
    <span class="lu-step"><b>3</b> Import</span>
</div>

@if($hasPreview)
<form method="POST" action="{{ route('crm.leads.upload.confirm') }}">
    @csrf
    <input type="hidden" name="import_token" value="{{ $preview['import_token'] }}">

    <div class="lu-card">
        <h3>{{ $preview['file_name'] ?? 'File' }} · {{ (int) ($preview['total_rows'] ?? 0) }} rows</h3>
        <p>Match your file columns to CRM fields. Example: Phone → Mobile.</p>

        @foreach($requiredFields as $field)
            @php $selected = $preview['suggested_mapping'][$field['key']] ?? null; @endphp
            <div class="lu-row">
                <label>{{ $field['label'] }} <span style="color:#ef4444">*</span></label>
                <select name="mapping[{{ $field['key'] }}]" required>
                    <option value="">Select column</option>
                    @foreach(($preview['headers'] ?? []) as $index => $header)
                        <option value="{{ $index }}" {{ (string)$selected === (string)$index ? 'selected' : '' }}>
                            {{ $header !== '' ? $header : ('Column '.($index+1)) }}
                        </option>
                    @endforeach
                </select>
            </div>
        @endforeach

        <details class="lu-more">
            <summary>More fields (optional)</summary>
            <div class="lu-opt" style="margin-top:10px">
                @foreach($optionalFields as $field)
                    @php $selected = $preview['suggested_mapping'][$field['key']] ?? null; @endphp
                    <div>
                        <label>{{ $field['label'] }}</label>
                        <select name="mapping[{{ $field['key'] }}]">
                            <option value="">Skip</option>
                            @foreach(($preview['headers'] ?? []) as $index => $header)
                                <option value="{{ $index }}" {{ (string)$selected === (string)$index ? 'selected' : '' }}>
                                    {{ $header !== '' ? $header : ('Column '.($index+1)) }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            </div>
        </details>

        @if(!empty($preview['preview_rows']))
            <details class="lu-more" style="margin-top:10px">
                <summary>Preview rows</summary>
                <div class="lu-preview">
                    <table>
                        <thead>
                            <tr>
                                @foreach(($preview['headers'] ?? []) as $header)
                                    <th>{{ $header }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(array_slice($preview['preview_rows'], 0, 3) as $row)
                                <tr>
                                    @foreach(($preview['headers'] ?? []) as $i => $header)
                                        <td>{{ $row[$i] ?? '' }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @endif
    </div>

    <div class="lu-actions">
        <a href="{{ route('crm.leads.uploads', ['reset' => 1]) }}">Different file</a>
        <button type="submit" class="submit-btn">Import</button>
    </div>
</form>
@else
<div class="lu-home">
    <div class="upload-lead-card">
        <h3>Upload leads</h3>
        <p style="text-align:center;margin:0 0 12px;font-size:12.5px;color:#64748b">
            Upload CSV/Excel, then match columns like Phone → Mobile.
        </p>

        <form method="POST" action="{{ route('crm.leads.upload.preview') }}" enctype="multipart/form-data" id="uploadLeadForm">
            @csrf
            <label class="upload-lead-box" id="leadUploadBox">
                <div class="upload-lead-icon"><i data-lucide="cloud-upload"></i></div>
                <div class="upload-lead-text">Click or drag file here</div>
                <div class="upload-lead-format">.csv, .xls, .xlsx</div>
                <input type="file" id="leadFile" name="file" class="lead-file-input" accept=".csv,.xls,.xlsx,.txt" required>
            </label>

            <div class="upload-file-section uploaded-section" id="uploadedSection" hidden>
                <div class="upload-file-title">Selected</div>
                <div class="upload-file-row uploaded-row">
                    <span id="uploadedFileName"></span>
                    <button type="button" class="upload-delete-btn" id="deleteUploadBtn" aria-label="Delete">
                        <i data-lucide="trash-2"></i>
                    </button>
                </div>
            </div>

            <div class="upload-submit-wrap">
                <button type="submit" class="submit-btn">Next</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const fileInput = document.getElementById('leadFile');
    const uploadedSection = document.getElementById('uploadedSection');
    const uploadedFileName = document.getElementById('uploadedFileName');
    const deleteUploadBtn = document.getElementById('deleteUploadBtn');
    const uploadBox = document.getElementById('leadUploadBox');

    function clearFile() {
        fileInput.value = '';
        uploadedFileName.textContent = '';
        uploadedSection.hidden = true;
    }

    function setFile(file) {
        if (!file) return clearFile();
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (['csv','xls','xlsx','txt'].indexOf(ext) === -1) {
            alert('Use a CSV, XLS or XLSX file.');
            return;
        }
        const dt = new DataTransfer();
        dt.items.add(file);
        fileInput.files = dt.files;
        uploadedFileName.textContent = file.name;
        uploadedSection.hidden = false;
        if (window.lucide) lucide.createIcons();
    }

    fileInput.addEventListener('click', e => e.stopPropagation());
    fileInput.addEventListener('change', function () {
        this.files.length ? setFile(this.files[0]) : clearFile();
    });
    deleteUploadBtn.addEventListener('click', e => { e.preventDefault(); e.stopPropagation(); clearFile(); });

    if (uploadBox) {
        let dragCount = 0;
        uploadBox.addEventListener('dragenter', e => { e.preventDefault(); dragCount++; uploadBox.classList.add('is-dragover'); });
        uploadBox.addEventListener('dragover', e => { e.preventDefault(); if (e.dataTransfer) e.dataTransfer.dropEffect = 'copy'; });
        uploadBox.addEventListener('dragleave', e => { e.preventDefault(); dragCount--; if (dragCount <= 0) { dragCount = 0; uploadBox.classList.remove('is-dragover'); } });
        uploadBox.addEventListener('drop', e => {
            e.preventDefault(); dragCount = 0; uploadBox.classList.remove('is-dragover');
            if (e.dataTransfer && e.dataTransfer.files.length) setFile(e.dataTransfer.files[0]);
        });
    }
});
</script>
@endif

</div>
</main>
@endsection
