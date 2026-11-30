<?php
session_start();
require_once 'config/database.php';
require_once 'batalkan_kedaluwarsa.php';
if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit();
}
batalkanPesananKedaluwarsa($koneksi);

$nama_bulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$mode = $_GET['rekap'] ?? 'harian';
if (!in_array($mode, ['harian', 'bulanan', 'tahunan'], true)) { $mode = 'harian'; }
$bulan_pilih = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $_GET['bulan'] ?? '') ? $_GET['bulan'] : date('Y-m');
$tahun_pilih = preg_match('/^\d{4}$/', $_GET['tahun'] ?? '') ? intval($_GET['tahun']) : intval(date('Y'));

$agregat = "COUNT(*) AS total_pesanan, SUM(CASE WHEN status_pesanan = 'dibatalkan' THEN 1 ELSE 0 END) AS dibatalkan, SUM(CASE WHEN status_pembayaran = 'lunas' THEN 1 ELSE 0 END) AS lunas, SUM(CASE WHEN status_pesanan <> 'dibatalkan' AND status_pembayaran IN ('belum_bayar', 'menunggu_verifikasi') THEN 1 ELSE 0 END) AS menunggu, SUM(CASE WHEN status_pembayaran = 'lunas' THEN total_tagihan ELSE 0 END) AS pendapatan";

$rekap_baris = [];
if ($mode === 'harian') {
    $awal = strtotime($bulan_pilih . '-01');
    $jumlah_hari = intval(date('t', $awal));
    $label_periode = $nama_bulan[intval(date('n', $awal))] . ' ' . date('Y', $awal);
    for ($h = 1; $h <= $jumlah_hari; $h++) {
        $kunci = date('Y-m-', $awal) . str_pad($h, 2, '0', STR_PAD_LEFT);
        $rekap_baris[$kunci] = ['label' => str_pad($h, 2, '0', STR_PAD_LEFT) . ' ' . $nama_bulan[intval(date('n', $awal))], 'pendek' => (string) $h];
    }
    $batas_awal = date('Y-m-01 00:00:00', $awal);
    $batas_akhir = date('Y-m-01 00:00:00', strtotime('+1 month', $awal));
    $sql_rekap = "SELECT DATE(waktu_pesan) AS kunci, $agregat FROM pesanan WHERE waktu_pesan >= '$batas_awal' AND waktu_pesan < '$batas_akhir' GROUP BY DATE(waktu_pesan)";
} elseif ($mode === 'bulanan') {
    $label_periode = 'Tahun ' . $tahun_pilih;
    for ($b = 1; $b <= 12; $b++) {
        $kunci = $tahun_pilih . '-' . str_pad($b, 2, '0', STR_PAD_LEFT);
        $rekap_baris[$kunci] = ['label' => $nama_bulan[$b] . ' ' . $tahun_pilih, 'pendek' => substr($nama_bulan[$b], 0, 3)];
    }
    $sql_rekap = "SELECT DATE_FORMAT(waktu_pesan, '%Y-%m') AS kunci, $agregat FROM pesanan WHERE YEAR(waktu_pesan) = $tahun_pilih GROUP BY DATE_FORMAT(waktu_pesan, '%Y-%m')";
} else {
    $tahun_ini = intval(date('Y'));
    $hasil_min = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT MIN(YEAR(waktu_pesan)) AS tahun_awal FROM pesanan"));
    $tahun_awal = max(intval($hasil_min['tahun_awal'] ?? $tahun_ini) ?: $tahun_ini, $tahun_ini - 9);
    $label_periode = 'Semua tahun';
    for ($t = $tahun_awal; $t <= $tahun_ini; $t++) {
        $rekap_baris[(string) $t] = ['label' => 'Tahun ' . $t, 'pendek' => (string) $t];
    }
    $sql_rekap = "SELECT YEAR(waktu_pesan) AS kunci, $agregat FROM pesanan WHERE YEAR(waktu_pesan) >= $tahun_awal GROUP BY YEAR(waktu_pesan)";
}

foreach ($rekap_baris as $kunci => $isi) {
    $rekap_baris[$kunci] += ['total_pesanan' => 0, 'lunas' => 0, 'menunggu' => 0, 'dibatalkan' => 0, 'pendapatan' => 0];
}
$hasil_rekap = mysqli_query($koneksi, $sql_rekap);
while ($r = mysqli_fetch_assoc($hasil_rekap)) {
    $kunci = (string) $r['kunci'];
    if (isset($rekap_baris[$kunci])) {
        $rekap_baris[$kunci]['total_pesanan'] = intval($r['total_pesanan']);
        $rekap_baris[$kunci]['lunas'] = intval($r['lunas']);
        $rekap_baris[$kunci]['menunggu'] = intval($r['menunggu']);
        $rekap_baris[$kunci]['dibatalkan'] = intval($r['dibatalkan']);
        $rekap_baris[$kunci]['pendapatan'] = (float) $r['pendapatan'];
    }
}

$rekap_total = ['total_pesanan' => 0, 'lunas' => 0, 'menunggu' => 0, 'dibatalkan' => 0, 'pendapatan' => 0];
$maks_pendapatan = 0;
foreach ($rekap_baris as $isi) {
    foreach ($rekap_total as $kunci_total => $nilai) { $rekap_total[$kunci_total] += $isi[$kunci_total]; }
    $maks_pendapatan = max($maks_pendapatan, $isi['pendapatan']);
}
$rata_rata_lunas = $rekap_total['lunas'] > 0 ? $rekap_total['pendapatan'] / $rekap_total['lunas'] : 0;
$param_rekap = http_build_query(['rekap' => $mode, 'bulan' => $bulan_pilih, 'tahun' => $tahun_pilih]);
$tahun_bawah = min(intval(date('Y')) - 5, $tahun_pilih);
$tahun_atas = max(intval(date('Y')), $tahun_pilih);

if (isset($_GET['unduh'])) {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="rekap-pesanan-' . $mode . '-' . date('Ymd') . '.csv"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Periode', 'Total pesanan', 'Lunas', 'Menunggu pembayaran', 'Dibatalkan', 'Pendapatan (Rp)'], ';');
    foreach ($rekap_baris as $isi) {
        fputcsv($out, [$isi['label'], $isi['total_pesanan'], $isi['lunas'], $isi['menunggu'], $isi['dibatalkan'], (int) round($isi['pendapatan'])], ';');
    }
    fputcsv($out, ['Total ' . $label_periode, $rekap_total['total_pesanan'], $rekap_total['lunas'], $rekap_total['menunggu'], $rekap_total['dibatalkan'], (int) round($rekap_total['pendapatan'])], ';');
    fclose($out);
    exit();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rekapitulasi Pesanan - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        body { background: #f8fafc; font-family: 'Plus Jakarta Sans', sans-serif; color: #0f172a; }
        .navbar-admin { background: #0f172a; padding: 15px 0; }
        .logo-raster { color: #2373F4; font-weight: 900; letter-spacing: -0.5px; }
        .logo-grafik { color: #ffffff; font-weight: 900; letter-spacing: -0.5px; }
        .nav-link-admin { color: #94a3b8; font-weight: 600; padding: 8px 16px; border-radius: 8px; transition: 0.3s; text-decoration: none;}
        .nav-link-admin:hover, .nav-link-admin.active { color: #ffffff; background: rgba(255,255,255,0.1); }
        .card-admin { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.03); }
        .table-admin th { background: #f1f5f9; color: #475569; font-weight: 700; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.5px; padding: 1rem; border-bottom: 2px solid #e2e8f0;}
        .table-admin td { padding: 1rem; vertical-align: middle; border-bottom: 1px solid #f1f5f9; }
        .tile-rekap { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 14px; padding: 14px 16px; height: 100%; }
        .tile-rekap small { display: block; font-size: 0.75rem; font-weight: 700; color: #64748b; margin-bottom: 4px; }
        .tile-rekap strong { font-size: 1.35rem; font-weight: 800; font-variant-numeric: tabular-nums; line-height: 1.15; display: block; overflow-wrap: anywhere; }
        .tile-utama { background: #eff6ff; border-color: #bfdbfe; }
        .tile-utama strong { color: #2373F4; }
        .chart-rekap { display: flex; align-items: flex-end; gap: 4px; height: 170px; padding-top: 8px; }
        .kolom-chart { flex: 1; min-width: 0; height: 100%; display: flex; flex-direction: column; cursor: default; }
        .batang-wrap { flex: 1; display: flex; align-items: flex-end; border-bottom: 1px solid #cbd5e1; }
        .batang { width: 100%; background: #2373F4; border-radius: 4px 4px 0 0; opacity: 0.88; transition: opacity 0.2s; }
        .kolom-chart:hover .batang { opacity: 1; background: #1d5ec9; }
        .lbl-chart { margin-top: 4px; font-size: 0.65rem; font-weight: 600; color: #64748b; text-align: center; overflow: hidden; white-space: nowrap; }
        .tabel-rekap { max-height: 340px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 12px; }
        .tabel-rekap .table-admin th, .tabel-rekap .table-admin td { padding: 0.55rem 1rem; }
        .tabel-rekap thead th { position: sticky; top: 0; z-index: 1; }
        .tabel-rekap tfoot td { background: #f1f5f9; font-weight: 800; border-top: 2px solid #e2e8f0; }
        .baris-nol td { color: #94a3b8; }
        @media print {
            body { background: #ffffff; }
            .navbar-admin, .no-print, .navbar-admin-cetak { display: none !important; }
            .card-admin { box-shadow: none; border: 0; }
            .tabel-rekap { max-height: none; overflow: visible; }
        }
    </style>
</head>
<body>
    <nav class="navbar-admin mb-4">
        <div class="container-fluid px-4 d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-4">
                <a href="admin_pesanan.php" class="text-decoration-none fs-4 me-3">
                    <span class="logo-raster">RASTER</span><span class="logo-grafik">GRAFIK</span>
                    <span class="text-secondary fs-6 fw-normal ms-2 border-start border-secondary ps-2">Admin Panel</span>
                </a>
                <a href="admin_pesanan.php" class="nav-link-admin"><i class="bi bi-cart-check me-2"></i>Kelola Pesanan</a>
                <a href="admin_rekap.php" class="nav-link-admin active"><i class="bi bi-bar-chart-line me-2"></i>Rekapitulasi</a>
                <a href="admin_kategori.php" class="nav-link-admin"><i class="bi bi-tags me-2"></i>Kelola Kategori</a>
                <a href="admin_produk.php" class="nav-link-admin"><i class="bi bi-box-seam me-2"></i>Kelola Produk</a>
            </div>
            <div class="d-flex align-items-center gap-3">
                <span class="text-light fw-medium"><i class="bi bi-person-circle me-2 text-primary"></i> <?= htmlspecialchars($_SESSION['nama'] ?? 'Admin'); ?></span>
                <a href="logout.php" class="btn btn-outline-danger btn-sm fw-bold px-3 border-danger border-opacity-50">Keluar</a>
            </div>
        </div>
    </nav>
    <div class="container-fluid px-4 pb-5">
        <div class="card-admin p-4 mb-4" id="rekap">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                <div>
                    <h3 class="fw-bold m-0 fs-5"><i class="bi bi-bar-chart-line text-primary me-2"></i>Rekapitulasi pesanan</h3>
                    <small class="text-muted fw-medium">Dihitung otomatis dari data pesanan. Pendapatan hanya dari pesanan yang lunas.</small>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2 no-print">
                    <div class="btn-group" role="group" aria-label="Periode rekapitulasi">
                        <?php foreach (['harian' => 'Harian', 'bulanan' => 'Bulanan', 'tahunan' => 'Tahunan'] as $kunci_mode => $nama_mode): ?>
                            <a href="?<?= http_build_query(['rekap' => $kunci_mode, 'bulan' => $bulan_pilih, 'tahun' => $tahun_pilih]); ?>#rekap" class="btn btn-sm fw-bold <?= $mode === $kunci_mode ? 'btn-primary' : 'btn-outline-primary'; ?>"><?= $nama_mode; ?></a>
                        <?php endforeach; ?>
                    </div>
                    <form method="GET" class="d-flex align-items-center gap-2 m-0">
                        <input type="hidden" name="rekap" value="<?= $mode; ?>">
                        <?php if ($mode === 'harian'): ?>
                            <input type="hidden" name="tahun" value="<?= $tahun_pilih; ?>">
                            <input type="month" name="bulan" value="<?= htmlspecialchars($bulan_pilih); ?>" class="form-control form-control-sm fw-semibold" onchange="this.form.submit()" aria-label="Pilih bulan">
                        <?php elseif ($mode === 'bulanan'): ?>
                            <input type="hidden" name="bulan" value="<?= htmlspecialchars($bulan_pilih); ?>">
                            <select name="tahun" class="form-select form-select-sm fw-semibold" onchange="this.form.submit()" aria-label="Pilih tahun">
                                <?php for ($t = $tahun_atas; $t >= $tahun_bawah; $t--): ?>
                                    <option value="<?= $t; ?>" <?= $t === $tahun_pilih ? 'selected' : ''; ?>><?= $t; ?></option>
                                <?php endfor; ?>
                            </select>
                        <?php else: ?>
                            <input type="hidden" name="bulan" value="<?= htmlspecialchars($bulan_pilih); ?>">
                            <input type="hidden" name="tahun" value="<?= $tahun_pilih; ?>">
                        <?php endif; ?>
                    </form>
                    <a href="?<?= $param_rekap; ?>&unduh=1" class="btn btn-outline-secondary btn-sm fw-bold"><i class="bi bi-download me-1"></i>CSV</a>
                    <button type="button" class="btn btn-outline-secondary btn-sm fw-bold" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
                </div>
            </div>

            <div class="fw-bold mb-3">Periode: <?= htmlspecialchars($label_periode); ?></div>

            <div class="row row-cols-2 row-cols-lg-5 g-3 mb-4">
                <div class="col"><div class="tile-rekap"><small>Total pesanan</small><strong><?= $rekap_total['total_pesanan']; ?></strong></div></div>
                <div class="col"><div class="tile-rekap tile-utama"><small>Pendapatan</small><strong>Rp <?= number_format($rekap_total['pendapatan'], 0, ',', '.'); ?></strong></div></div>
                <div class="col"><div class="tile-rekap"><small>Lunas</small><strong><?= $rekap_total['lunas']; ?></strong></div></div>
                <div class="col"><div class="tile-rekap"><small>Menunggu pembayaran</small><strong><?= $rekap_total['menunggu']; ?></strong></div></div>
                <div class="col"><div class="tile-rekap"><small>Dibatalkan</small><strong><?= $rekap_total['dibatalkan']; ?></strong></div></div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="small fw-bold text-muted">Pendapatan per <?= $mode === 'harian' ? 'hari' : ($mode === 'bulanan' ? 'bulan' : 'tahun'); ?></span>
                <span class="small fw-semibold text-muted">Rata-rata per pesanan lunas: Rp <?= number_format($rata_rata_lunas, 0, ',', '.'); ?></span>
            </div>
            <div class="chart-rekap" role="img" aria-label="Grafik pendapatan <?= htmlspecialchars($label_periode); ?>">
                <?php foreach ($rekap_baris as $isi):
                    $tinggi = $maks_pendapatan > 0 ? max(($isi['pendapatan'] / $maks_pendapatan) * 100, $isi['pendapatan'] > 0 ? 3 : 0) : 0;
                ?>
                    <div class="kolom-chart" title="<?= htmlspecialchars($isi['label']); ?>: Rp <?= number_format($isi['pendapatan'], 0, ',', '.'); ?> (<?= $isi['total_pesanan']; ?> pesanan)">
                        <div class="batang-wrap"><div class="batang" style="height: <?= round($tinggi, 1); ?>%"></div></div>
                        <span class="lbl-chart"><?= htmlspecialchars($isi['pendek']); ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($maks_pendapatan == 0): ?>
                <p class="small fw-medium text-muted text-center mt-2 mb-0">Belum ada pendapatan pada periode ini.</p>
            <?php endif; ?>

            <div class="tabel-rekap mt-3">
                <table class="table table-admin table-sm mb-0">
                    <thead>
                        <tr>
                            <th>Periode</th>
                            <th class="text-end">Pesanan</th>
                            <th class="text-end">Lunas</th>
                            <th class="text-end">Menunggu</th>
                            <th class="text-end">Dibatalkan</th>
                            <th class="text-end">Pendapatan</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rekap_baris as $isi): ?>
                            <tr class="<?= $isi['total_pesanan'] == 0 ? 'baris-nol' : ''; ?>">
                                <td class="fw-semibold"><?= htmlspecialchars($isi['label']); ?></td>
                                <td class="text-end"><?= $isi['total_pesanan']; ?></td>
                                <td class="text-end"><?= $isi['lunas']; ?></td>
                                <td class="text-end"><?= $isi['menunggu']; ?></td>
                                <td class="text-end"><?= $isi['dibatalkan']; ?></td>
                                <td class="text-end fw-bold">Rp <?= number_format($isi['pendapatan'], 0, ',', '.'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td>Total</td>
                            <td class="text-end"><?= $rekap_total['total_pesanan']; ?></td>
                            <td class="text-end"><?= $rekap_total['lunas']; ?></td>
                            <td class="text-end"><?= $rekap_total['menunggu']; ?></td>
                            <td class="text-end"><?= $rekap_total['dibatalkan']; ?></td>
                            <td class="text-end">Rp <?= number_format($rekap_total['pendapatan'], 0, ',', '.'); ?></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

    </div>
</body>
</html>