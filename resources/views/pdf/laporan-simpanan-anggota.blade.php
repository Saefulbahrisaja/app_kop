<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 14px 18px 24px; }
        body { font-family: DejaVu Sans, sans-serif; color: #1e293b; font-size: 9px; }
        .title { background: #0e7772; color: #fff; text-align: center; padding: 8px; font-size: 19px; font-weight: bold; }
        .subtitle { background: #c9f8ef; color: #075e59; text-align: center; padding: 5px; font-size: 14px; font-weight: bold; margin-bottom: 26px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #0e7772; color: #fff; border: 1px solid #aab9bb; padding: 6px 4px; text-align: center; }
        td { border: 1px solid #cbd5d6; padding: 4px; }
        tbody tr:nth-child(odd) { background: #effcf8; }
        .center { text-align: center; }
        .money { white-space: nowrap; text-align: right; }
        .total { font-weight: bold; }
        .footer { position: fixed; bottom: -12px; right: 0; color: #64748b; font-size: 8px; }
    </style>
</head>
<body>
    <div class="title">KOPERASI SILIH TULUNGAN</div>
    <div class="subtitle">SIMPANAN ANGGOTA SAMPAI {{ mb_strtoupper($tanggalCetak) }}</div>
    <table>
        <thead>
            <tr>
                <th style="width: 3%">NO</th>
                <th style="width: 7%">Tahun<br>Masuk</th>
                <th style="width: 18%">NAMA ANGGOTA</th>
                <th style="width: 12%">SIMPANAN<br>POKOK</th>
                <th style="width: 12%">SIMPANAN<br>WAJIB</th>
                <th style="width: 12%">SIMPANAN<br>MANASUKA</th>
                <th style="width: 13%">TOTAL SIMPANAN<br>(SP + SW + SM)</th>
                <th style="width: 13%">SISA PINJAMAN<br>REGULER</th>
                <th style="width: 10%">DANTAL</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $index => $row)
                <tr>
                    <td class="center">{{ $index + 1 }}</td>
                    <td class="center">{{ $row['tahun_masuk'] ?: '-' }}</td>
                    <td>{{ $row['nama'] }}</td>
                    <td class="money">Rp. {{ $row['simpanan_pokok'] ? number_format($row['simpanan_pokok'], 0, ',', '.') : '-' }}</td>
                    <td class="money">Rp. {{ $row['simpanan_wajib'] ? number_format($row['simpanan_wajib'], 0, ',', '.') : '-' }}</td>
                    <td class="money">Rp. {{ $row['simpanan_manasuka'] ? number_format($row['simpanan_manasuka'], 0, ',', '.') : '-' }}</td>
                    <td class="money total">Rp. {{ number_format($row['total_simpanan'], 0, ',', '.') }}</td>
                    <td class="money">Rp. {{ $row['sisa_pinjaman_reguler'] ? number_format($row['sisa_pinjaman_reguler'], 0, ',', '.') : '-' }}</td>
                    <td class="money">Rp. {{ $row['dantal'] ? number_format($row['dantal'], 0, ',', '.') : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="center">Belum ada data anggota.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="footer">Dicetak {{ $tanggalCetak }} · Halaman {PAGE_NUM} dari {PAGE_COUNT}</div>
</body>
</html>
