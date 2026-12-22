<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 3px 4px 12px; }
        body {
            margin: 0;
            padding: 0;
            color: #1e293b;
            font-family: DejaVu Sans, sans-serif;
            font-size: 9.2px;
        }
        .title {
            height: 31px;
            line-height: 31px;
            background: #0f766e;
            color: #fff;
            text-align: center;
            font-size: 18px;
            font-weight: bold;
        }
        .subtitle {
            height: 23px;
            line-height: 23px;
            margin-bottom: 31px;
            background: #ccfbf1;
            color: #115e59;
            text-align: center;
            font-size: 13px;
            font-weight: bold;
        }
        table.report {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
        }
        thead { display: table-header-group; }
        th {
            height: 31px;
            padding: 2px 3px;
            border: 1px solid #b9c9c9;
            background: #0f766e;
            color: #fff;
            text-align: center;
            vertical-align: middle;
            font-size: 9px;
            line-height: 12px;
        }
        td {
            height: 17px;
            padding: 1px 4px;
            border: 1px solid #cbd5d6;
            vertical-align: middle;
            line-height: 14px;
        }
        tbody tr:nth-child(odd) { background: #effcf8; }
        .center { text-align: center; }
        .name { white-space: nowrap; }
        .money { white-space: nowrap; }
        .currency { float: left; }
        .amount { float: right; text-align: right; }
        .total { font-weight: bold; }
    </style>
</head>
<body>
    <div class="title">KOPERASI SILIH TULUNGAN</div>
    <div class="subtitle">SIMPANAN ANGGOTA SAMPAI {{ mb_strtoupper($tanggalCetak) }}</div>

    <table class="report">
        <colgroup>
            <col style="width: 3.5%">
            <col style="width: 6%">
            <col style="width: 18.2%">
            <col style="width: 11.5%">
            <col style="width: 11.5%">
            <col style="width: 12%">
            <col style="width: 12.8%">
            <col style="width: 12.8%">
            <col style="width: 11.7%">
        </colgroup>
        <thead>
            <tr>
                <th>NO</th>
                <th>Tahun<br>Masuk</th>
                <th>NAMA ANGGOTA</th>
                <th>SIMPANAN<br>POKOK</th>
                <th>SIMPANAN<br>WAJIB</th>
                <th>SIMPANAN<br>MANASUKA</th>
                <th>TOTAL SIMPANAN<br>(SP + SW + SM)</th>
                <th>SISA PINJAMAN<br>REGULER</th>
                <th>DANTAL</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $index => $row)
                <tr>
                    <td class="center">{{ $index + 1 }}</td>
                    <td class="center">{{ $row['tahun_masuk'] ?: '-' }}</td>
                    <td class="name">{{ $row['nama'] }}</td>
                    <td class="money"><span class="currency">Rp.</span><span class="amount">{{ $row['simpanan_pokok'] ? number_format($row['simpanan_pokok'], 0, ',', '.') : '-' }}</span></td>
                    <td class="money"><span class="currency">Rp.</span><span class="amount">{{ $row['simpanan_wajib'] ? number_format($row['simpanan_wajib'], 0, ',', '.') : '-' }}</span></td>
                    <td class="money"><span class="currency">Rp.</span><span class="amount">{{ $row['simpanan_manasuka'] ? number_format($row['simpanan_manasuka'], 0, ',', '.') : '-' }}</span></td>
                    <td class="money total"><span class="currency">Rp.</span><span class="amount">{{ number_format($row['total_simpanan'], 0, ',', '.') }}</span></td>
                    <td class="money"><span class="currency">Rp.</span><span class="amount">{{ $row['sisa_pinjaman_reguler'] ? number_format($row['sisa_pinjaman_reguler'], 0, ',', '.') : '-' }}</span></td>
                    <td class="money"><span class="currency">Rp.</span><span class="amount">{{ $row['dantal'] ? number_format($row['dantal'], 0, ',', '.') : '-' }}</span></td>
                </tr>
            @empty
                <tr><td colspan="9" class="center">Belum ada data anggota.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
