<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Laporan Hutang Mitra Aktif per Konveksi</title>
    <style>
        @page { margin: 16px 20px; }
        body { font-family: sans-serif; font-size: 9.5px; color: #1e293b; line-height: 1.35; margin: 0; }
        .header-table { width: 100%; border-bottom: 2px solid #7c3aed; padding-bottom: 8px; margin-bottom: 12px; }
        .title { font-size: 16px; font-weight: bold; color: #312e81; text-transform: uppercase; margin: 0; }
        .subtitle { font-size: 9px; color: #64748b; margin: 2px 0 0 0; }
        .badge { display: inline-block; padding: 3px 8px; border-radius: 4px; font-size: 8.5px; font-weight: bold; text-transform: uppercase; background-color: #ede9fe; color: #5b21b6; }

        .meta-bar { width: 100%; background-color: #f8fafc; border: 1px solid #e2e8f0; margin-bottom: 12px; border-collapse: collapse; }
        .meta-bar td { padding: 5px 8px; font-size: 9px; }

        .summary-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary-box { border: 1px solid #cbd5e1; padding: 7px 8px; background-color: #ffffff; text-align: center; vertical-align: top; }
        .summary-label { font-size: 8px; text-transform: uppercase; color: #64748b; font-weight: bold; margin-bottom: 2px; }
        .summary-val { font-size: 12px; font-weight: bold; color: #0f172a; }
        .summary-sub { font-size: 7.5px; color: #64748b; margin-top: 2px; }
        .summary-highlight { background-color: #f5f3ff; border: 2px solid #7c3aed; }

        .section-title { font-size: 11px; font-weight: bold; color: #1e293b; margin: 12px 0 5px; border-left: 3px solid #7c3aed; padding-left: 6px; text-transform: uppercase; }

        table.data-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.data-table th, table.data-table td { border: 1px solid #e2e8f0; padding: 4px 6px; font-size: 8.5px; }
        table.data-table th { background-color: #f1f5f9; color: #334155; font-weight: bold; text-transform: uppercase; font-size: 7.8px; }
        table.data-table tr.subtotal-row td { background-color: #f8fafc; font-weight: bold; border-top: 1.5px solid #cbd5e1; }
        table.data-table tr.net-row td { background-color: #f5f3ff; font-weight: bold; color: #4338ca; border-top: 1.5px solid #a5b4fc; }
        table.data-table tr.grand-row td { background-color: #312e81; color: #ffffff; font-weight: bold; }

        .seller-block { margin-bottom: 12px; page-break-inside: avoid; }
        .seller-header { width: 100%; background-color: #eef2ff; border: 1px solid #c7d2fe; border-bottom: none; border-collapse: collapse; }
        .seller-header td { padding: 5px 8px; }
        .seller-name { font-size: 10px; font-weight: bold; color: #312e81; }
        .seller-meta { font-size: 8px; color: #475569; }

        .text-left { text-align: left; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .text-sky { color: #0284c7; }
        .text-emerald { color: #059669; }
        .text-purple { color: #7c3aed; }
        .text-amber { color: #b45309; }
        .text-rose { color: #e11d48; }
        .font-bold { font-weight: bold; }

        .empty-cell { text-align: center; color: #94a3b8; font-style: italic; padding: 8px; }
        .footer-note { margin-top: 16px; text-align: center; font-size: 8px; color: #94a3b8; border-top: 1px dashed #cbd5e1; padding-top: 6px; }
    </style>
</head>
<body>
    <!-- Header -->
    <table class="header-table">
        <tr>
            <td>
                <h1 class="title">Laporan Hutang All Mitra Aktif per Konveksi</h1>
                <p class="subtitle">Warehub v2 &mdash; Rekapitulasi Sisa Hutang Modal (Stock In HPP &minus; Stock Out HPP) Berdasarkan Konveksi</p>
            </td>
            <td class="text-right" style="vertical-align: top;">
                <span class="badge">Mitra Aktif Only</span>
                <p class="subtitle" style="margin-top: 3px;">Dicetak: {{ date('d M Y H:i') }} WIB</p>
            </td>
        </tr>
    </table>

    <!-- Filter Meta -->
    <table class="meta-bar">
        <tr>
            <td style="width: 28%;"><strong>Periode:</strong> {{ $selectedPeriod ? $selectedPeriod->name : 'Semua Periode' }}</td>
            <td style="width: 44%;"><strong>Konveksi:</strong> {{ !empty($hasKonveksiFilter) ? implode(', ', $selectedKonveksiNames) : 'Semua Konveksi' }}</td>
            <td style="width: 28%;" class="text-right"><strong>Mitra:</strong> {{ $search ? '"' . $search . '"' : 'Semua Aktif' }} ({{ number_format($summary['total_sellers']) }})</td>
        </tr>
    </table>

    <!-- Executive Summary -->
    <table class="summary-table">
        <tr>
            @if(empty($hasKonveksiFilter))
                <td class="summary-box" style="width: 20%;">
                    <div class="summary-label">Total Stock In (HPP)</div>
                    <div class="summary-val text-sky">Rp {{ number_format($summary['total_in_hpp'], 0, ',', '.') }}</div>
                    <div class="summary-sub">{{ number_format($summary['total_in_qty']) }} pcs masuk</div>
                </td>
                <td class="summary-box" style="width: 20%;">
                    <div class="summary-label">Total Stock Out (HPP)</div>
                    <div class="summary-val text-emerald">Rp {{ number_format($summary['total_out_hpp'], 0, ',', '.') }}</div>
                    <div class="summary-sub">{{ number_format($summary['total_out_qty']) }} pcs keluar</div>
                </td>
                <td class="summary-box" style="width: 20%;">
                    <div class="summary-label">Sisa Hutang Konveksi</div>
                    <div class="summary-val text-amber">Rp {{ number_format($summary['total_sisa_konveksi'], 0, ',', '.') }}</div>
                    <div class="summary-sub">Sisa stok: {{ number_format($summary['total_sisa_qty']) }} pcs</div>
                </td>
                <td class="summary-box" style="width: 18%;">
                    <div class="summary-label">Penyesuaian Saldo</div>
                    <div class="summary-val {{ $summary['total_adjustments'] >= 0 ? 'text-purple' : 'text-rose' }}">Rp {{ number_format($summary['total_adjustments'], 0, ',', '.') }}</div>
                    <div class="summary-sub">Adjustments mitra</div>
                </td>
                <td class="summary-box summary-highlight" style="width: 22%;">
                    <div class="summary-label" style="color: #4338ca;">Total Net Sisa Hutang</div>
                    <div class="summary-val" style="color: #312e81; font-size: 13px;">Rp {{ number_format($summary['total_net_debt'], 0, ',', '.') }}</div>
                    <div class="summary-sub" style="color: #5b21b6;">Likuidasi: {{ number_format($summary['overall_liquidation'], 1, ',', '.') }}%</div>
                </td>
            @else
                <td class="summary-box" style="width: 25%;">
                    <div class="summary-label">Total Stock In (HPP)</div>
                    <div class="summary-val text-sky">Rp {{ number_format($summary['total_in_hpp'], 0, ',', '.') }}</div>
                    <div class="summary-sub">{{ number_format($summary['total_in_qty']) }} pcs masuk</div>
                </td>
                <td class="summary-box" style="width: 25%;">
                    <div class="summary-label">Total Stock Out (HPP)</div>
                    <div class="summary-val text-emerald">Rp {{ number_format($summary['total_out_hpp'], 0, ',', '.') }}</div>
                    <div class="summary-sub">{{ number_format($summary['total_out_qty']) }} pcs keluar</div>
                </td>
                <td class="summary-box" style="width: 25%;">
                    <div class="summary-label">Sisa Qty Stok</div>
                    <div class="summary-val">{{ number_format($summary['total_sisa_qty']) }} pcs</div>
                    <div class="summary-sub">{{ number_format($summary['total_konveksis']) }} konveksi terpilih</div>
                </td>
                <td class="summary-box summary-highlight" style="width: 25%;">
                    <div class="summary-label" style="color: #4338ca;">Total Sisa Hutang Terpilih</div>
                    <div class="summary-val" style="color: #312e81; font-size: 13px;">Rp {{ number_format($summary['total_sisa_konveksi'], 0, ',', '.') }}</div>
                    <div class="summary-sub" style="color: #5b21b6;">Likuidasi: {{ number_format($summary['overall_liquidation'], 1, ',', '.') }}%</div>
                </td>
            @endif
        </tr>
    </table>

    <!-- Rekap Gabungan per Konveksi -->
    <div class="section-title">1. Rekap Gabungan Hutang Semua Mitra Aktif per Konveksi</div>
    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 24px;">No</th>
                <th class="text-left">Nama Konveksi</th>
                <th class="text-center" style="width: 55px;">Jml Mitra</th>
                <th class="text-right" style="width: 60px;">Qty In</th>
                <th class="text-right" style="width: 105px;">Stock In HPP</th>
                <th class="text-right" style="width: 60px;">Qty Out</th>
                <th class="text-right" style="width: 105px;">Stock Out HPP</th>
                <th class="text-right" style="width: 60px;">Sisa Qty</th>
                <th class="text-right" style="width: 110px;">Sisa Hutang</th>
                <th class="text-center" style="width: 58px;">Likuidasi</th>
            </tr>
        </thead>
        <tbody>
            @forelse($konveksiSummary as $idx => $k)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="font-bold">
                        {{ $k['name'] }}
                        @if(!empty($k['contact']))
                            <span style="font-weight: normal; color: #64748b;">({{ $k['contact'] }})</span>
                        @endif
                    </td>
                    <td class="text-center">{{ number_format($k['seller_count']) }}</td>
                    <td class="text-right">{{ number_format($k['in_qty']) }}</td>
                    <td class="text-right text-sky">Rp {{ number_format($k['in_hpp'], 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($k['out_qty']) }}</td>
                    <td class="text-right text-emerald">Rp {{ number_format($k['out_hpp'], 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($k['sisa_qty']) }}</td>
                    <td class="text-right font-bold {{ $k['sisa_hutang'] >= 0 ? 'text-amber' : 'text-rose' }}">Rp {{ number_format($k['sisa_hutang'], 0, ',', '.') }}</td>
                    <td class="text-center">{{ number_format($k['liquidation_rate'], 1, ',', '.') }}%</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="empty-cell">Belum ada data mutasi stok berdasarkan konveksi untuk mitra aktif.</td>
                </tr>
            @endforelse
            @if(count($konveksiSummary) > 0)
                <tr class="grand-row">
                    <td colspan="3" class="text-left">TOTAL GABUNGAN SEMUA KONVEKSI</td>
                    <td class="text-right">{{ number_format($summary['total_in_qty']) }}</td>
                    <td class="text-right">Rp {{ number_format($summary['total_in_hpp'], 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($summary['total_out_qty']) }}</td>
                    <td class="text-right">Rp {{ number_format($summary['total_out_hpp'], 0, ',', '.') }}</td>
                    <td class="text-right">{{ number_format($summary['total_sisa_qty']) }}</td>
                    <td class="text-right">Rp {{ number_format($summary['total_sisa_konveksi'], 0, ',', '.') }}</td>
                    <td class="text-center">{{ number_format($summary['overall_liquidation'], 1, ',', '.') }}%</td>
                </tr>
            @endif
        </tbody>
    </table>

    <!-- Rincian Per Mitra Aktif -->
    <div class="section-title" style="margin-top: 16px;">2. Rincian Hutang per Mitra Aktif Berdasarkan Konveksi</div>

    @forelse($sellerReports as $sIdx => $sr)
        <div class="seller-block">
            <table class="seller-header">
                <tr>
                    <td style="width: 60%;">
                        <span class="seller-name">{{ $sIdx + 1 }}. {{ $sr['seller_name'] }}</span>
                        <span class="seller-meta"> &bull; Brand: {{ $sr['brand_name'] }} &bull; Telp: {{ $sr['phone'] }}</span>
                    </td>
                    <td class="text-right seller-meta" style="width: 40%;">
                        {{ !empty($hasKonveksiFilter) ? 'Sisa Hutang Konveksi Terpilih:' : 'Net Hutang Mitra:' }} <strong style="color: #4338ca; font-size: 9.5px;">Rp {{ number_format(!empty($hasKonveksiFilter) ? $sr['total_sisa_konveksi'] : $sr['net_debt'], 0, ',', '.') }}</strong>
                        &bull; Likuidasi: <strong>{{ number_format($sr['liquidation_rate'], 1, ',', '.') }}%</strong>
                    </td>
                </tr>
            </table>
            <table class="data-table" style="margin-bottom: 0;">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 24px;">No</th>
                        <th class="text-left">Konveksi</th>
                        <th class="text-right" style="width: 60px;">Qty In</th>
                        <th class="text-right" style="width: 110px;">Stock In HPP (+)</th>
                        <th class="text-right" style="width: 60px;">Qty Out</th>
                        <th class="text-right" style="width: 110px;">Stock Out HPP (&minus;)</th>
                        <th class="text-right" style="width: 60px;">Sisa Qty</th>
                        <th class="text-right" style="width: 115px;">Sisa Hutang</th>
                        <th class="text-center" style="width: 58px;">Likuidasi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($sr['konveksis'] as $kIdx => $k)
                        <tr>
                            <td class="text-center">{{ $kIdx + 1 }}</td>
                            <td class="font-bold">{{ $k['name'] }}</td>
                            <td class="text-right">{{ number_format($k['in_qty']) }}</td>
                            <td class="text-right text-sky">Rp {{ number_format($k['in_hpp'], 0, ',', '.') }}</td>
                            <td class="text-right">{{ number_format($k['out_qty']) }}</td>
                            <td class="text-right text-emerald">Rp {{ number_format($k['out_hpp'], 0, ',', '.') }}</td>
                            <td class="text-right">{{ number_format($k['sisa_qty']) }}</td>
                            <td class="text-right font-bold {{ $k['sisa_hutang'] >= 0 ? 'text-amber' : 'text-rose' }}">Rp {{ number_format($k['sisa_hutang'], 0, ',', '.') }}</td>
                            <td class="text-center">{{ number_format($k['liquidation_rate'], 1, ',', '.') }}%</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="empty-cell">Tidak ada mutasi stok konveksi pada filter ini.</td>
                        </tr>
                    @endforelse
                    <tr class="subtotal-row">
                        <td colspan="2" class="text-left">Subtotal Konveksi &mdash; {{ $sr['seller_name'] }}</td>
                        <td class="text-right">{{ number_format($sr['total_in_qty']) }}</td>
                        <td class="text-right text-sky">Rp {{ number_format($sr['total_in_hpp'], 0, ',', '.') }}</td>
                        <td class="text-right">{{ number_format($sr['total_out_qty']) }}</td>
                        <td class="text-right text-emerald">Rp {{ number_format($sr['total_out_hpp'], 0, ',', '.') }}</td>
                        <td class="text-right">{{ number_format($sr['total_sisa_qty']) }}</td>
                        <td class="text-right text-amber">Rp {{ number_format($sr['total_sisa_konveksi'], 0, ',', '.') }}</td>
                        <td class="text-center">{{ number_format($sr['liquidation_rate'], 1, ',', '.') }}%</td>
                    </tr>
                    @if(abs($sr['adjustments']) > 0.001)
                        <tr class="net-row">
                            <td colspan="7" class="text-right">Penyesuaian Saldo Manual (Adjustments): <span class="{{ $sr['adjustments'] >= 0 ? 'text-purple' : 'text-rose' }}">Rp {{ number_format($sr['adjustments'], 0, ',', '.') }}</span> &nbsp;|&nbsp; Net Sisa Hutang Mitra:</td>
                            <td class="text-right">Rp {{ number_format($sr['net_debt'], 0, ',', '.') }}</td>
                            <td class="text-center">&mdash;</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    @empty
        <div class="empty-cell" style="border: 1px solid #e2e8f0;">Tidak ada mitra aktif ditemukan.</div>
    @endforelse

    <div class="footer-note">
        Dokumen ini digenerate otomatis oleh Warehub v2 pada {{ date('d M Y H:i') }} WIB.
        Rumus: Sisa Hutang Konveksi = Stock In HPP &minus; Stock Out HPP (termasuk perhitungan komponen bundle). Net Hutang Mitra = Sisa Hutang Konveksi + Penyesuaian Saldo.
    </div>
</body>
</html>
