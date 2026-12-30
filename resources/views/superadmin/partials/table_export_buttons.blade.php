@php
    $exportTable = $exportTable ?? '';
    $exportFilename = $exportFilename ?? 'export';
    $exportSkipLast = isset($exportSkipLast) ? (bool) $exportSkipLast : false;
    $exportSkipColumns = $exportSkipColumns ?? ['Action', 'Actions'];
    $exportFields = $exportFields ?? [];
    $exportTitle = $exportTitle ?? $exportFilename;
@endphp

<div class="filter-group export-filter"
     data-export-table="{{ $exportTable }}"
     data-export-filename="{{ $exportFilename }}"
     data-export-title="{{ $exportTitle }}"
     data-export-skip-last="{{ $exportSkipLast ? '1' : '0' }}"
     data-export-skip-columns="{{ e(json_encode(array_values($exportSkipColumns))) }}"
     @if(!empty($exportFields))
     data-export-fields="{{ e(json_encode(array_values($exportFields))) }}"
     @endif>
    <h6>Export :</h6>
    <div class="export-options">
        <button type="button" class="export-btn excel" data-export="excel">
            <i data-lucide="file-spreadsheet"></i>
            <span>Excel</span>
        </button>
        <button type="button" class="export-btn print" data-export="print">
            <i data-lucide="printer"></i>
            <span>Print</span>
        </button>
        <button type="button" class="export-btn pdf" data-export="pdf">
            <i data-lucide="file-text"></i>
            <span>PDF</span>
        </button>
    </div>
</div>
