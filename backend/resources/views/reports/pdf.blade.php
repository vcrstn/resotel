<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>{{ $hotelName ?? 'Resotel' }} — {{ $title }}</title>
    <style>
        @page {
            margin: 34px 28px 40px 28px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            color: #142247;
            margin: 0;
            padding: 0;
            line-height: 1.35;
        }

        /* Branded Header */
        .header-table {
            width: 100%;
            border-collapse: collapse;
            border-bottom: 2.5px solid #e5b45c;
            padding-bottom: 10px;
            margin-bottom: 14px;
        }

        .header-table td {
            vertical-align: bottom;
            padding: 0 0 10px 0;
        }

        .brand-row {
            width: 100%;
            border-collapse: collapse;
        }

        .brand-logo-cell {
            width: 44px;
            vertical-align: middle;
            padding: 0 10px 0 0 !important;
        }

        .brand-logo-img {
            max-width: 38px;
            max-height: 38px;
            display: block;
            border-radius: 4px;
        }

        .brand-eyebrow {
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: #c89340;
            margin: 0 0 2px 0;
        }

        .report-title {
            font-size: 16px;
            font-weight: bold;
            color: #142247;
            margin: 0 0 3px 0;
        }

        .report-subtitle {
            font-size: 8.5px;
            color: #475569;
            margin: 0;
        }

        .meta-right {
            text-align: right;
            font-size: 8px;
            color: #475569;
            line-height: 1.45;
        }

        .meta-strong {
            color: #142247;
            font-weight: bold;
        }

        /* Truncation / Filter Notices */
        .notice-box {
            width: 100%;
            background-color: #fffbeb;
            border: 1px solid #d97706;
            color: #92400e;
            padding: 6px 10px;
            font-size: 8px;
            margin-bottom: 12px;
        }

        /* KPI Summary Grid (DomPDF-safe table layout, flush with header & data table) */
        .kpi-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin: 0 0 14px 0;
        }

        .kpi-card {
            background-color: #f8fafc;
            border: 1px solid #cbd5e1;
            border-top: 2px solid #142247;
            padding: 7px 10px;
            vertical-align: top;
        }

        .kpi-label {
            font-size: 7px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748b;
            margin-bottom: 3px;
        }

        .kpi-value {
            font-size: 12px;
            font-weight: bold;
            color: #142247;
        }

        /* Data Table */
        .data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .data-table thead {
            display: table-header-group;
        }

        .data-table tfoot {
            display: table-footer-group;
        }

        .data-table tr {
            page-break-inside: avoid;
        }

        .data-table th {
            background-color: #142247;
            color: #ffffff;
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.35px;
            text-align: left;
            padding: 7px 6px;
            border-bottom: 2px solid #e5b45c;
            word-wrap: break-word;
        }

        .data-table td {
            font-size: 8px;
            color: #1e293b;
            padding: 6px 6px;
            border-bottom: 1px solid #e2e8f0;
            vertical-align: top;
            word-wrap: break-word;
        }

        .data-table tbody tr:nth-child(even) td {
            background-color: #f8fafc;
        }

        .text-right {
            text-align: right;
            padding-right: 12px !important;
        }

        .text-muted {
            color: #64748b;
        }

        .text-warning {
            color: #b45309;
            font-weight: bold;
        }

        .empty-cell {
            text-align: center;
            color: #64748b;
            padding: 20px 10px !important;
            font-size: 8.5px;
        }

        /* Summary Row Count Note */
        .footer-meta {
            margin-top: 10px;
            font-size: 7.5px;
            color: #64748b;
        }

        /* Fixed Running Footer */
        .pdf-footer {
            position: fixed;
            bottom: -24px;
            left: 0;
            right: 0;
            height: 18px;
            border-top: 1px solid #cbd5e1;
            padding-top: 4px;
            font-size: 7px;
            color: #64748b;
        }

        .pdf-footer-table {
            width: 100%;
            border-collapse: collapse;
        }

        .page-number:after {
            content: counter(page);
        }
    </style>
</head>
<body>
    <div class="pdf-footer">
        <table class="pdf-footer-table">
            <tr>
                <td>{{ $hotelName ?? 'Resotel' }} Hotel Management System &middot; Confidential Operational Report</td>
                <td class="text-right">Page <span class="page-number"></span></td>
            </tr>
        </table>
    </div>

    <table class="header-table">
        <tr>
            <td>
                <table class="brand-row">
                    <tr>
                        @if(!empty($hotelLogoDataUri))
                            <td class="brand-logo-cell">
                                <img src="{{ $hotelLogoDataUri }}" alt="{{ $hotelName ?? 'Resotel' }} Logo" class="brand-logo-img" />
                            </td>
                        @endif
                        <td style="padding: 0;">
                            <div class="brand-eyebrow">{{ strtoupper($hotelName ?? 'Resotel') }} &middot; STAY. RELAX. RECONNECT.</div>
                            <div class="report-title">{{ $title }}</div>
                            <div class="report-subtitle">
                                Period: <span class="meta-strong">{{ $periodLabel }}</span>
                                @if(!empty($search))
                                    &nbsp;&middot;&nbsp; Search: <span class="meta-strong">"{{ $search }}"</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                </table>
            </td>
            <td class="meta-right" style="width: 220px;">
                <div>Generated: <span class="meta-strong">{{ $generatedAt }}</span></div>
                <div>Timezone: Asia/Manila</div>
                <div>Records Included: <span class="meta-strong">{{ $exportedCount }}</span>@if(!empty($exportMeta['truncated'])) of {{ $exportMeta['total_matching'] }}@endif</div>
            </td>
        </tr>
    </table>

    @if(!empty($exportMeta['truncated']))
        <div class="notice-box">
            <strong>Notice:</strong> This PDF contains the first {{ $exportMeta['exported_count'] }} of {{ $exportMeta['total_matching'] }} matching records (maximum export limit: {{ $exportMeta['max_rows'] }} rows). Narrow the date range or search query for a complete export.
        </div>
    @endif

    @if(!empty($summaryCards))
        <table class="kpi-table">
            <tr>
                @foreach($summaryCards as $card)
                    <td class="kpi-card" style="width: {{ round(100 / count($summaryCards), 2) }}%;">
                        <div class="kpi-label">{{ $card['title'] }}</div>
                        <div class="kpi-value">{{ $card['value'] }}</div>
                    </td>
                @endforeach
            </tr>
        </table>
    @endif

    <table class="data-table">
        <thead>
            <tr>
                @foreach($columns as $col)
                    <th style="width: {{ $col['width'] }};{{ !empty($col['align']) ? ' text-align: '.$col['align'].';' : '' }}">
                        {{ $col['label'] }}
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($columns as $col)
                        @php
                            $val = $row[$col['key']] ?? '—';
                            $isRefund = !empty($row['_is_refund']) && $col['key'] === 'amount';
                        @endphp
                        <td class="{{ !empty($col['align']) ? 'text-'.$col['align'] : '' }} {{ $isRefund ? 'text-warning' : '' }}">
                            {{ $val }}
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($columns) }}" class="empty-cell">
                        No {{ strtolower($categoryLabel) }} records found for the selected date range and filters.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer-meta">
        End of {{ $title }} &middot; Total rows displayed: {{ $exportedCount }}.
    </div>
</body>
</html>
