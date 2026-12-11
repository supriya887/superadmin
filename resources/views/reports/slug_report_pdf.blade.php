<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 20px 25px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #1f2937; line-height: 1.3; }
        .header-title { font-size: 16px; font-weight: bold; color: #111827; text-transform: uppercase; margin: 0; }
        .header-subtitle { font-size: 9px; color: #6b7280; margin: 3px 0 0; }
        .meta-line { font-size: 8px; color: #9ca3af; margin: 2px 0 12px; }
        
        /* Tables */
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th { background: #0b5cad; color: #ffffff; font-weight: bold; font-size: 8px; padding: 5px 3px; text-align: center; border: 1px solid #0b5cad; }
        td { padding: 4px 3px; border: 1px solid #e5e7eb; text-align: center; font-size: 8px; }
        td.l { text-align: left; font-weight: bold; }
        td.metric-lbl { text-align: left; font-weight: bold; background: #ffffff; width: 85px; }
        tr:nth-child(even) td { background: #f8fafc; }
        tr:nth-child(even) td.metric-lbl { background: #ffffff; }

        /* Chart container */
        .chart-box { width: 100%; margin: 8px 0 10px; border: 1px solid #f1f5f9; padding: 6px 4px; background: #ffffff; }
        
        .divider { border-top: 1px solid #cbd5e1; margin: 16px 0 12px; }
        .section-title { font-size: 12px; font-weight: bold; color: #111827; margin: 0 0 6px; }
    </style>
</head>
<body>
    <div class="header-title">{{ $title }}</div>
    <div class="header-subtitle">{{ $description }}</div>
    <div class="meta-line">
        @if(!empty($partnerName)){{ $partnerName }} &nbsp;|&nbsp; @endif
        Period: {{ $period }} &nbsp;|&nbsp; Generated: {{ $generatedAt }}
    </div>

    {{-- Chart Visualization --}}
    @php
        $cols = $table['columns'] ?? [];
        $colCount = count($cols);
        $allValues = [];
        foreach ($table['rows'] ?? [] as $r) {
            foreach ($r['values'] ?? [] as $v) {
                $allValues[] = (float) $v;
            }
        }
        $maxVal = !empty($allValues) ? max($allValues) : 0;
        if ($maxVal <= 0) { $maxVal = 100; }
        // Round maxVal up to clean number
        $magnitude = pow(10, max(1, floor(log10($maxVal))));
        $maxChartVal = ceil($maxVal / $magnitude) * $magnitude;
        if ($maxChartVal <= 0) { $maxChartVal = 100; }
        $tick1 = $maxChartVal;
        $tick2 = round($maxChartVal * 0.66, 1);
        $tick3 = round($maxChartVal * 0.33, 1);
        $tick4 = 0.0;

        $chartWidth = 700;
        $chartHeight = 150;
        $plotLeft = 65;
        $plotRight = 680;
        $plotTop = 15;
        $plotBottom = 120;
        $plotWidth = $plotRight - $plotLeft;
        $plotHeight = $plotBottom - $plotTop;
        $barWidth = $colCount > 0 ? max(2, min(14, floor(($plotWidth / $colCount) * 0.6))) : 8;
    @endphp

    <div class="chart-box">
        <svg width="100%" height="150" viewBox="0 0 700 150">
            <!-- Y-Axis Labels & Gridlines -->
            <text x="14" y="68" transform="rotate(-90 14 68)" text-anchor="middle" font-size="8" font-weight="bold" fill="#374151">Count / Amount</text>
            
            <text x="58" y="{{ $plotTop + 3 }}" text-anchor="end" font-size="7.5" fill="#6b7280">{{ number_format($tick1, 1, '.', '') }}</text>
            <line x1="{{ $plotLeft }}" y1="{{ $plotTop }}" x2="{{ $plotRight }}" y2="{{ $plotTop }}" stroke="#e5e7eb" stroke-dasharray="2,2" />

            <text x="58" y="{{ $plotTop + ($plotHeight * 0.33) + 3 }}" text-anchor="end" font-size="7.5" fill="#6b7280">{{ number_format($tick2, 1, '.', '') }}</text>
            <line x1="{{ $plotLeft }}" y1="{{ $plotTop + ($plotHeight * 0.33) }}" x2="{{ $plotRight }}" y2="{{ $plotTop + ($plotHeight * 0.33) }}" stroke="#e5e7eb" stroke-dasharray="2,2" />

            <text x="58" y="{{ $plotTop + ($plotHeight * 0.66) + 3 }}" text-anchor="end" font-size="7.5" fill="#6b7280">{{ number_format($tick3, 1, '.', '') }}</text>
            <line x1="{{ $plotLeft }}" y1="{{ $plotTop + ($plotHeight * 0.66) }}" x2="{{ $plotRight }}" y2="{{ $plotTop + ($plotHeight * 0.66) }}" stroke="#e5e7eb" stroke-dasharray="2,2" />

            <text x="58" y="{{ $plotBottom + 3 }}" text-anchor="end" font-size="7.5" fill="#6b7280">0.0</text>
            <line x1="{{ $plotLeft }}" y1="{{ $plotBottom }}" x2="{{ $plotRight }}" y2="{{ $plotBottom }}" stroke="#9ca3af" />

            <!-- Bars & X Labels -->
            @foreach($cols as $idx => $colLabel)
                @php
                    $cx = $plotLeft + ($idx * ($plotWidth / max(1, $colCount))) + (($plotWidth / max(1, $colCount)) / 2);
                    $salesVal = (float) ($table['rows'][0]['values'][$idx] ?? 0);
                    $ordersVal = (float) ($table['rows'][1]['values'][$idx] ?? 0);
                    $renewalsVal = (float) ($table['rows'][2]['values'][$idx] ?? 0);
                    
                    $salesHeight = min($plotHeight, ($salesVal / $maxChartVal) * $plotHeight);
                    $salesY = $plotBottom - $salesHeight;
                @endphp

                <!-- Sales Bar -->
                @if($salesHeight > 0)
                    <rect x="{{ $cx - ($barWidth / 2) }}" y="{{ $salesY }}" width="{{ $barWidth }}" height="{{ $salesHeight }}" fill="#00c0a3" rx="1" />
                @endif

                <!-- Orders / Renewals Indicator Line/Dot -->
                @if($ordersVal > 0)
                    @php
                        $ordersHeight = min($plotHeight, ($ordersVal / $maxChartVal) * $plotHeight);
                        $ordersY = max($plotTop, $plotBottom - $ordersHeight);
                    @endphp
                    <circle cx="{{ $cx }}" cy="{{ $ordersY }}" r="2.5" fill="#f59e0b" />
                @endif

                <!-- X Axis Date Label (rotated) -->
                <text x="{{ $cx }}" y="{{ $plotBottom + 12 }}" font-size="6.5" text-anchor="end" transform="rotate(-45 {{ $cx }} {{ $plotBottom + 12 }})" fill="#4b5563">{{ $colLabel }}</text>
            @endforeach

            <!-- Dotted base line -->
            <line x1="{{ $plotLeft }}" y1="{{ $plotBottom }}" x2="{{ $plotRight }}" y2="{{ $plotBottom }}" stroke="#3b82f6" stroke-width="1.5" stroke-dasharray="3,3" />

            <!-- Legend below chart -->
            <circle cx="260" cy="142" r="3" fill="#00c0a3" />
            <text x="267" y="145" font-size="8" fill="#374151">Sales (₹)</text>

            <circle cx="330" cy="142" r="3" fill="#f59e0b" />
            <text x="337" y="145" font-size="8" fill="#374151">Orders</text>

            <circle cx="390" cy="142" r="3" fill="#3b82f6" />
            <text x="397" y="145" font-size="8" fill="#374151">Renewals</text>
        </svg>
    </div>

    {{-- Matrix Table Chunked (16 cols max per chunk so it fits neatly) --}}
    @php
        $chunkSize = 16;
        $chunks = array_chunk($cols, $chunkSize, true);
    @endphp

    @foreach($chunks as $chunk)
        <table style="margin-bottom: 6px;">
            <tr>
                <th class="metric-lbl" style="background:#0b5cad; color:#fff;">Metric</th>
                @foreach($chunk as $i => $colName)
                    <th>{{ $colName }}</th>
                @endforeach
            </tr>
            @foreach($table['rows'] ?? [] as $row)
                <tr>
                    <td class="metric-lbl">{{ $row['label'] ?? '-' }}</td>
                    @foreach($chunk as $i => $colName)
                        @php
                            $val = $row['values'][$i] ?? 0;
                            $formatted = is_numeric($val) && (float)$val > 0
                                ? (str_contains(strtolower($row['label'] ?? ''), 'sales') ? number_format((float)$val, 1) : $val)
                                : '0';
                        @endphp
                        <td>{{ $formatted }}</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    @endforeach

    <div class="divider"></div>

    {{-- Records Section --}}
    <div class="section-title">Records</div>
    <table>
        <thead>
            <tr>
                <th style="width: 11%;">Date</th>
                <th style="width: 11%;">Order No</th>
                <th style="width: 18%;">Company</th>
                <th style="width: 22%;">Plan</th>
                <th style="width: 14%;">Domain</th>
                <th style="width: 6%;">License</th>
                <th style="width: 11%;">Enrollment Type</th>
                <th style="width: 7%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $rec)
                <tr>
                    <td>{{ $rec['date'] ?? '-' }}</td>
                    <td class="l">{{ $rec['order_no'] ?? '-' }}</td>
                    <td class="l">{{ $rec['company_name'] ?? '-' }}</td>
                    <td class="l">{{ $rec['plan_name'] ?? '-' }}</td>
                    <td class="l">{{ $rec['domain_name'] ?? '-' }}</td>
                    <td>{{ $rec['licenses'] ?? 1 }}</td>
                    <td>{{ $rec['enrollment_type'] ?? 'New Service' }}</td>
                    <td>{{ $rec['status'] ?? 'Active' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" style="padding: 10px; color: #9ca3af;">No records found for this period.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>

