<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Berita Acara Peminjaman Inventaris Kantor #{{ $loan->loan_code }}</title>
    <style>
        body { font-family: sans-serif; font-size: 11px; color: #1e293b; line-height: 1.45; }
        .header { text-align: center; margin-bottom: 18px; border-bottom: 2px solid #4f46e5; padding-bottom: 10px; }
        .header h2 { margin: 0; color: #312e81; text-transform: uppercase; font-size: 16px; letter-spacing: 0.5px; }
        .header p { margin: 4px 0 0; font-size: 10px; color: #64748b; }
        .doc-code { display: inline-block; margin-top: 6px; padding: 3px 10px; background: #eef2ff; color: #3730a3; font-weight: bold; border-radius: 4px; font-size: 11px; }
        .section-title { font-size: 11px; font-weight: bold; text-transform: uppercase; color: #334155; background: #f1f5f9; padding: 5px 8px; border-left: 3px solid #4f46e5; margin: 14px 0 8px; }
        table.meta-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.meta-table td { padding: 4px 6px; vertical-align: top; font-size: 11px; }
        table.asset-table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.asset-table th, table.asset-table td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
        table.asset-table th { background-color: #312e81; color: #ffffff; font-weight: bold; text-transform: uppercase; font-size: 9px; }
        .terms-box { margin-top: 14px; border: 1px solid #cbd5e1; background: #f8fafc; padding: 8px 12px; font-size: 10px; color: #475569; }
        .terms-box ol { margin: 4px 0 0 16px; padding: 0; }
        .terms-box li { margin-bottom: 3px; }
        table.sign-table { width: 100%; margin-top: 28px; border-collapse: collapse; }
        table.sign-table td { width: 50%; text-align: center; vertical-align: top; padding: 6px; }
        .sign-space { height: 65px; }
        .badge { display: inline-block; padding: 2px 7px; border-radius: 3px; font-size: 9px; font-weight: bold; text-transform: uppercase; }
        .badge-borrowed { background: #fef3c7; color: #92400e; }
        .badge-returned { background: #d1fae5; color: #065f46; }
        .badge-problem { background: #ffe4e6; color: #9f1239; }
        .footer { margin-top: 24px; text-align: right; font-size: 9px; color: #94a3b8; border-top: 1px dashed #e2e8f0; padding-top: 6px; }
    </style>
</head>
<body>
    @php
        $conditionLabels = [
            'baik' => 'Baik / Normal',
            'rusak_ringan' => 'Rusak Ringan',
            'rusak_berat' => 'Rusak Berat',
            'hilang' => 'Hilang',
        ];
        $statusLabels = [
            'borrowed' => 'Sedang Dipinjam',
            'partial_returned' => 'Dikembalikan Sebagian',
            'returned' => 'Sudah Dikembalikan',
            'problem' => 'Selesai (Rusak / Hilang)',
        ];
        $unitPrice = (float) ($loan->asset?->purchase_price ?? 0);
        $totalAssetVal = $unitPrice * (int) $loan->qty;
    @endphp

    <div class="header">
        <h2>Berita Acara Serah Terima Peminjaman Inventaris Kantor</h2>
        <p>Warehub v2 — Manajemen Aset & Inventaris Operasional Kantor</p>
        <div class="doc-code">No. Dokumen: {{ $loan->loan_code }}</div>
    </div>

    <div class="section-title">1. Informasi Pihak Peminjam & Waktu Peminjaman</div>
    <table class="meta-table">
        <tr>
            <td style="width: 20%;"><strong>Mitra / Seller</strong></td>
            <td style="width: 32%;">: {{ $loan->seller?->seller_name ?? '-' }}</td>
            <td style="width: 20%;"><strong>Tanggal Pinjam</strong></td>
            <td style="width: 28%;">: {{ $loan->borrow_date?->format('d-m-Y') ?? '-' }}</td>
        </tr>
        <tr>
            <td><strong>Nama PIC Penerima</strong></td>
            <td>: {{ $loan->borrower_pic ?: ($loan->seller?->seller_name ?? '-') }}</td>
            <td><strong>Batas Waktu Kembali</strong></td>
            <td>: {{ $loan->due_date ? $loan->due_date->format('d-m-Y') : 'Selama Aktif Bermitra / Sesuai Kesepakatan' }}</td>
        </tr>
        <tr>
            <td><strong>No. HP / WhatsApp</strong></td>
            <td>: {{ $loan->borrower_phone ?: ($loan->seller?->phone ?? '-') }}</td>
            <td><strong>Status Saat Ini</strong></td>
            <td>:
                <span class="badge {{ $loan->status === 'returned' ? 'badge-returned' : ($loan->status === 'problem' ? 'badge-problem' : 'badge-borrowed') }}">
                    {{ $statusLabels[$loan->status] ?? strtoupper($loan->status) }}
                </span>
            </td>
        </tr>
        <tr>
            <td><strong>Keperluan</strong></td>
            <td colspan="3">: {{ $loan->purpose ?: 'Operasional Mitra / Seller' }}</td>
        </tr>
    </table>

    <div class="section-title">2. Rincian Barang Inventaris Kantor yang Dipinjam</div>
    <table class="asset-table">
        <thead>
            <tr>
                <th style="width: 14%;">Kode Aset</th>
                <th style="width: 28%;">Nama Barang & Merk</th>
                <th style="width: 18%;">Serial Number</th>
                <th style="width: 10%;">Qty Pinjam</th>
                <th style="width: 14%;">Kondisi Keluar</th>
                <th style="width: 16%;">Nilai Aset</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><strong>{{ $loan->asset?->asset_code ?? '-' }}</strong></td>
                <td>
                    <strong>{{ $loan->asset?->name ?? '-' }}</strong><br>
                    <small style="color: #64748b;">Kategori: {{ $loan->asset?->category ?? '-' }}{{ $loan->asset?->brand_model ? ' • ' . $loan->asset->brand_model : '' }}</small>
                </td>
                <td>{{ $loan->asset?->serial_number ?: '-' }}</td>
                <td><strong>{{ $loan->qty }} unit</strong></td>
                <td>{{ $conditionLabels[$loan->condition_out] ?? $loan->condition_out }}</td>
                <td>{{ $totalAssetVal > 0 ? 'Rp ' . number_format($totalAssetVal, 0, ',', '.') : '-' }}</td>
            </tr>
        </tbody>
    </table>

    @if($loan->note)
        <p style="margin-top: 8px;"><strong>Catatan Serah Terima:</strong> {{ $loan->note }}</p>
    @endif

    @if($loan->returned_qty > 0 || $loan->return_date)
        <div class="section-title">3. Riwayat Pengembalian Barang</div>
        <table class="meta-table">
            <tr>
                <td style="width: 20%;"><strong>Tanggal Kembali</strong></td>
                <td style="width: 32%;">: {{ $loan->return_date?->format('d-m-Y') ?? '-' }}</td>
                <td style="width: 20%;"><strong>Qty Dikembalikan</strong></td>
                <td style="width: 28%;">: {{ $loan->returned_qty }} dari {{ $loan->qty }} unit</td>
            </tr>
            <tr>
                <td><strong>Kondisi Saat Kembali</strong></td>
                <td>: {{ $loan->condition_in ? ($conditionLabels[$loan->condition_in] ?? $loan->condition_in) : '-' }}</td>
                <td><strong>Diterima Admin</strong></td>
                <td>: {{ $loan->receivedByUser?->name ?? '-' }}</td>
            </tr>
            @if($loan->return_note)
            <tr>
                <td><strong>Catatan Kembali</strong></td>
                <td colspan="3">: {{ $loan->return_note }}</td>
            </tr>
            @endif
        </table>
    @endif

    <div class="terms-box">
        <strong>Ketentuan Peminjaman Barang Inventaris Kantor:</strong>
        <ol>
            <li>Barang inventaris di atas adalah aset milik kantor yang dipinjamkan untuk menunjang kegiatan operasional Mitra/Seller.</li>
            <li>Pihak Peminjam wajib menjaga, merawat, dan tidak memindahtangankan aset tanpa persetujuan tertulis dari pihak kantor.</li>
            <li>Apabila terjadi kerusakan akibat kelalaian atau kehilangan selama masa peminjaman, Pihak Peminjam bertanggung jawab melakukan perbaikan atau penggantian sesuai nilai aset yang tercatat.</li>
            <li>Pihak Peminjam wajib mengembalikan aset kantor dalam kondisi baik saat masa pinjam berakhir atau saat kerja sama kemitraan selesai.</li>
        </ol>
    </div>

    <table class="sign-table">
        <tr>
            <td>
                <strong>Diserahkan Oleh (Pihak Kantor)</strong><br>
                <small style="color: #64748b;">Admin Inventaris Kantor</small>
                <div class="sign-space"></div>
                <strong>( {{ $loan->handedByUser?->name ?? '______________________' }} )</strong>
            </td>
            <td>
                <strong>Diterima Oleh (Pihak Peminjam)</strong><br>
                <small style="color: #64748b;">Mitra / Seller: {{ $loan->seller?->seller_name ?? '-' }}</small>
                <div class="sign-space"></div>
                <strong>( {{ $loan->borrower_pic ?: ($loan->seller?->seller_name ?? '______________________') }} )</strong>
            </td>
        </tr>
    </table>

    <div class="footer">
        Dicetak otomatis dari sistem Warehub v2 pada {{ date('d-m-Y H:i') }} WIB
    </div>
</body>
</html>
