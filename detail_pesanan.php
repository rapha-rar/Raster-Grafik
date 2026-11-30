<?php
session_start();
require_once 'config/database.php';
require_once 'batalkan_kedaluwarsa.php';
batalkanPesananKedaluwarsa($koneksi);
if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'pelanggan') { header("Location: login.php"); exit(); }

$id_user = $_SESSION['id_user'];
$id_pesanan = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($id_pesanan == 0) { header("Location: dashboard_pelanggan.php"); exit(); }

function uraiCatatan($teks)
{
    $spek = [];
    $catatan = [];
    $alamat = '';
    foreach (preg_split('/\R/', (string) $teks) as $baris) {
        $baris = trim($baris);
        if ($baris === '') { continue; }
        if (strpos($baris, 'Spesifikasi: ') === 0) {
            foreach (explode('; ', substr($baris, 13)) as $pasang) {
                $p = explode(': ', $pasang, 2);
                if (count($p) === 2) { $spek[$p[0]] = $p[1]; }
            }
        } elseif (strpos($baris, 'Alamat pengiriman: ') === 0) {
            $alamat = substr($baris, 19);
        } elseif (strpos($baris, 'Catatan: ') === 0) {
            $catatan[] = substr($baris, 9);
        } else {
            $catatan[] = $baris;
        }
    }
    return [$spek, $catatan, $alamat];
}

function kelasStatus($nilai)
{
    $n = strtolower((string) $nilai);
    if (strpos($n, 'batal') !== false || strpos($n, 'tolak') !== false || strpos($n, 'kedaluwarsa') !== false) { return 'chip-bad'; }
    if (strpos($n, 'selesai') !== false || strpos($n, 'lunas') !== false || strpos($n, 'dikirim') !== false || strpos($n, 'siap') !== false) { return 'chip-ok'; }
    if (strpos($n, 'menunggu') !== false || strpos($n, 'belum') !== false) { return 'chip-wait'; }
    return 'chip-info';
}

function rupiah($angka)
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

if (isset($_POST['upload_bukti'])) {
    $dir_upload = "public/uploads/bukti_transfer/";
    if (!is_dir($dir_upload)) mkdir($dir_upload, 0777, true);
    if (isset($_FILES['bukti_bayar']) && $_FILES['bukti_bayar']['error'] == 0) {
        $ext = strtolower(pathinfo($_FILES['bukti_bayar']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'], true)) {
            echo "<script>alert('Format bukti pembayaran tidak didukung. Gunakan JPG, PNG, atau PDF.'); window.history.back();</script>";
            exit();
        }
        $nama_bukti = "BUKTI_" . $id_pesanan . "_" . time() . "." . $ext;
        move_uploaded_file($_FILES['bukti_bayar']['tmp_name'], $dir_upload . $nama_bukti);
        mysqli_query($koneksi, "UPDATE pesanan SET bukti_bayar = '$nama_bukti', status_pembayaran = 'menunggu_verifikasi' WHERE id_pesanan = $id_pesanan AND status_pesanan <> 'dibatalkan' AND id_user = " . intval($id_user));
        mysqli_query($koneksi, "INSERT INTO riwayat_status (id_pesanan, status, keterangan, diupdate_oleh) VALUES ($id_pesanan, 'Bukti Bayar Diunggah', 'Pelanggan telah mengunggah bukti pembayaran. Menunggu verifikasi dari Admin.', $id_user)");

        echo "
        <!DOCTYPE html>
        <html>
        <head>
            <script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script>
            <link href='https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700&display=swap' rel='stylesheet'>
            <style>body { font-family: 'Plus Jakarta Sans', sans-serif; }</style>
        </head>
        <body style='background-color:#f8fafc;'>
            <script>
                Swal.fire({
                    title: 'Bukti pembayaran terunggah',
                    text: 'Mohon tunggu verifikasi pembayaran dari tim admin kami.',
                    icon: 'success',
                    confirmButtonColor: '#2373F4',
                    confirmButtonText: 'OK'
                }).then(() => {
                    window.location.href = 'detail_pesanan.php?id=$id_pesanan';
                });
            </script>
        </body>
        </html>";
        exit();
    }
}

$query_pesanan = "SELECT p.*, d.*, pr.nama_produk, pr.tipe_harga, pr.gambar_katalog, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(p.waktu_pesan, INTERVAL 24 HOUR)) AS sisa_detik FROM pesanan p JOIN detail_pesanan d ON p.id_pesanan = d.id_pesanan JOIN produk pr ON d.id_produk = pr.id_produk WHERE p.id_pesanan = $id_pesanan AND p.id_user = $id_user";
$result = mysqli_query($koneksi, $query_pesanan);
if (mysqli_num_rows($result) == 0) { header("Location: dashboard_pelanggan.php"); exit(); }
$daftar_item = [];
while ($baris = mysqli_fetch_assoc($result)) { $daftar_item[] = $baris; }
$pesanan = $daftar_item[0];

$total_subtotal = 0;
$total_biaya_desain = 0;
$alamat_teks = trim((string) ($pesanan['alamat_pengiriman'] ?? ($pesanan['alamat'] ?? '')));
foreach ($daftar_item as $indeks => $baris) {
    $total_subtotal += $baris['subtotal'];
    $total_biaya_desain += $baris['biaya_desain_custom'];
    list($spek, $catatan_bebas, $alamat_baris) = uraiCatatan($baris['catatan_desain'] ?? '');
    $daftar_item[$indeks]['_spek'] = $spek;
    $daftar_item[$indeks]['_catatan'] = $catatan_bebas;
    if ($alamat_teks === '' && $alamat_baris !== '') { $alamat_teks = $alamat_baris; }
}

$query_riwayat = mysqli_query($koneksi, "SELECT * FROM riwayat_status WHERE id_pesanan = $id_pesanan ORDER BY waktu_update ASC");
$metode_pembayaran = !empty($pesanan['metode_pembayaran']) ? strtolower($pesanan['metode_pembayaran']) : 'qris';
$belum_bayar = ($pesanan['status_pembayaran'] == 'belum_bayar' && $pesanan['status_pesanan'] != 'dibatalkan');
$dibatalkan = ($pesanan['status_pesanan'] == 'dibatalkan');
$bisa_hitung_mundur = ($belum_bayar && $pesanan['status_pesanan'] == 'pending');
$label_pengiriman = ($pesanan['metode_pengiriman'] == 'kirim_ojol') ? 'Kirim via ojek online' : (($pesanan['metode_pengiriman'] == 'ambil_sendiri') ? 'Ambil sendiri di toko' : str_replace('_', ' ', $pesanan['metode_pengiriman']));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Pesanan <?= htmlspecialchars($pesanan['nomor_invoice']); ?> - Raster Grafik</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@75..100,700..900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <style>
        :root {
            --color-1: #2373F4; --color-2: #578EF5; --color-3: #65D0F4;
            --grad-primary: linear-gradient(135deg, var(--color-1) 0%, var(--color-2) 100%);
        }
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: #0f172a;
            background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 50%, #ffffff 100%);
            background-attachment: fixed;
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }

        .bg-shape1 { position: fixed; top: -10%; left: -10%; width: max(350px, 45vw); height: max(350px, 45vw); border-radius: 50%; background: var(--color-1); filter: blur(120px); opacity: 0.15; z-index: -1; }
        .bg-shape2 { position: fixed; bottom: -10%; right: -10%; width: max(400px, 50vw); height: max(400px, 50vw); border-radius: 50%; background: var(--color-3); filter: blur(120px); opacity: 0.18; z-index: -1; }

        #page-loader { position: fixed; inset: 0; background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(5px); display: flex; justify-content: center; align-items: center; z-index: 2147483000; opacity: 1; visibility: visible; transition: opacity 0.4s ease, visibility 0.4s ease; }
        #page-loader.fade-out { opacity: 0; visibility: hidden; pointer-events: none; }
        .loader-box { text-align: center; }
        .loader-mark { font-family: 'Archivo', 'Plus Jakarta Sans', sans-serif; font-stretch: 80%; font-weight: 800; font-size: 1.6rem; letter-spacing: -0.01em; color: #0f172a; }
        .loader-mark b { color: var(--color-1); font-weight: 800; }
        .loader-bar { width: 140px; height: 12px; margin: 14px auto 0; color: rgba(35, 115, 244, 0.5);
            background:
                repeating-linear-gradient(90deg, currentColor 0 1px, transparent 1px 10px) left bottom / 100% 6px no-repeat,
                repeating-linear-gradient(90deg, currentColor 0 1px, transparent 1px 50px) left bottom / 100% 12px no-repeat;
            animation: ukur 1.4s ease-in-out infinite; }
        @keyframes ukur { 0% { clip-path: inset(0 100% 0 0); } 60%, 100% { clip-path: inset(0 0 0 0); } }

        .navbar { background: rgba(255, 255, 255, 0.85) !important; backdrop-filter: blur(25px); border-bottom: 1px solid rgba(226, 232, 240, 0.8); }
        .navbar > .container { min-height: 52px; }

        .btn-nav { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .btn-nav:hover, .btn-nav:focus-visible { background: var(--grad-primary) !important; color: #ffffff !important; border-color: transparent !important; transform: translateY(-3px); box-shadow: 0 8px 20px rgba(35, 115, 244, 0.35) !important; }
        .btn-nav:focus-visible { outline: 3px solid rgba(101, 208, 244, 0.6); outline-offset: 2px; }

        .font-display, .page-title, .sect-title, .invoice-tag, .total-angka, .rek { font-family: 'Archivo', 'Plus Jakarta Sans', sans-serif; font-stretch: 80%; font-weight: 800; letter-spacing: -0.01em; }
        .page-title { font-size: clamp(1.8rem, 4vw, 2.6rem); line-height: 1.02; color: #0f172a; }
        .page-head { display: flex; align-items: flex-end; gap: 24px; }
        .ruler { flex: 1; height: 12px; margin-bottom: 4px; pointer-events: none; color: rgba(35, 115, 244, 0.4);
            background:
                repeating-linear-gradient(90deg, currentColor 0 1px, transparent 1px 10px) left bottom / 100% 6px no-repeat,
                repeating-linear-gradient(90deg, currentColor 0 1px, transparent 1px 50px) left bottom / 100% 12px no-repeat; }

        .card-glass { background: #ffffff; border: 1px solid rgba(87, 142, 245, 0.2); box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04); border-radius: 16px; }
        .sect-title { font-size: 1.35rem; line-height: 1; margin: 0; }

        .invoice-tag { display: inline-flex; align-items: center; gap: 6px; background: #0f172a; color: #ffffff; border-radius: 6px; padding: 5px 11px; font-size: 1rem; letter-spacing: 0.02em; }
        .chip { display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px; border-radius: 6px; font-size: 0.78rem; font-weight: 700; border: 1px solid transparent; }
        .chip-ok { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .chip-wait { background: #fffbeb; color: #b45309; border-color: #fde68a; }
        .chip-bad { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
        .chip-info { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }

        .item + .item { margin-top: 1.5rem; padding-top: 1.5rem; border-top: 1px solid #e2e8f0; }
        .item-head { display: flex; align-items: center; gap: 14px; }
        .item-thumb { width: 72px; height: 72px; border-radius: 12px; object-fit: cover; background: #f1f5f9; flex-shrink: 0; }
        .item-name { font-weight: 800; font-size: 1.05rem; line-height: 1.25; margin: 0; overflow-wrap: anywhere; }
        .item-no { font-size: 0.75rem; font-weight: 700; color: #64748b; margin-bottom: 2px; }
        .item-sub { margin-left: auto; text-align: right; font-weight: 800; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .spek { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin: 1rem 0 0; }
        .spek > div { background: #f8fafc; border: 1px solid rgba(87, 142, 245, 0.15); border-radius: 10px; padding: 10px 12px; min-width: 0; }
        .spek dt { font-size: 0.72rem; font-weight: 700; color: #64748b; margin: 0 0 2px; }
        .spek dd { margin: 0; font-weight: 700; font-size: 0.92rem; overflow-wrap: anywhere; }
        .spek dd a { color: var(--color-1); text-decoration: none; }
        .spek dd a:hover { text-decoration: underline; }
        .catatan-box { margin-top: 10px; padding: 12px; background: #ffffff; border-radius: 10px; border: 1px dashed #cbd5e1; font-size: 0.88rem; font-weight: 500; overflow-wrap: anywhere; }
        .catatan-box strong { display: block; font-size: 0.72rem; color: #64748b; margin-bottom: 4px; }
        .desain-box { margin-top: 10px; padding: 12px; background: #f8fafc; border-radius: 10px; border: 1px solid rgba(87, 142, 245, 0.15); }
        .desain-box > strong { display: block; font-size: 0.72rem; color: #64748b; margin-bottom: 8px; }
        .desain-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(115px, 1fr)); gap: 10px; }
        .desain-card { display: flex; flex-direction: column; border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; background: #ffffff; text-decoration: none; color: #0f172a; transition: transform 0.2s, border-color 0.2s, box-shadow 0.2s; cursor: pointer; width: 100%; }
        .desain-card:hover { transform: translateY(-2px); border-color: var(--color-2); box-shadow: 0 6px 16px rgba(35, 115, 244, 0.12); color: #0f172a; }
        .desain-thumb-wrap { position: relative; width: 100%; aspect-ratio: 4 / 3; background: #f1f5f9; display: flex; align-items: center; justify-content: center; overflow: hidden; }
        .desain-thumb-wrap img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .desain-thumb-wrap .desain-icon { font-size: 2rem; color: var(--color-1); }
        .desain-ext { position: absolute; top: 6px; right: 6px; background: rgba(15, 23, 42, 0.75); color: #ffffff; font-size: 0.62rem; font-weight: 800; padding: 2px 6px; border-radius: 6px; text-transform: uppercase; line-height: 1.2; }
        .desain-meta { padding: 6px 8px; display: flex; align-items: center; justify-content: space-between; gap: 6px; border-top: 1px solid #f1f5f9; width: 100%; }
        .desain-name { font-size: 0.72rem; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #334155; }
        .desain-act { font-size: 0.72rem; font-weight: 700; color: var(--color-1); flex-shrink: 0; }

        .kirim-box { margin-top: 1.5rem; padding: 14px 16px; border-radius: 12px; background: #f8fafc; border: 1px solid rgba(87, 142, 245, 0.15); font-size: 0.9rem; }
        .kirim-box strong { display: block; font-size: 0.72rem; color: #64748b; margin-bottom: 2px; }

        .sum { margin-top: 1.5rem; padding-top: 1rem; border-top: 1px solid #e2e8f0; }
        .sum-row { display: flex; justify-content: space-between; gap: 12px; padding: 7px 0; font-size: 0.92rem; font-weight: 500; }
        .sum-row span:last-child { font-weight: 700; font-variant-numeric: tabular-nums; }
        .sum-total { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; margin-top: 8px; padding-top: 14px; border-top: 1px solid #e2e8f0; }
        .sum-total span:first-child { font-size: 0.85rem; font-weight: 700; color: #64748b; }
        .total-angka { font-size: 2rem; line-height: 1.1; color: var(--color-1); font-variant-numeric: tabular-nums; }

        .pay-banner { display: none; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; margin-bottom: 1rem; border-radius: 14px; background: #ffffff; border: 1px solid rgba(35, 115, 244, 0.45); text-decoration: none; color: #0f172a; box-shadow: 0 4px 14px rgba(35, 115, 244, 0.1); }
        .pay-banner small { display: block; font-size: 0.72rem; font-weight: 700; color: #64748b; }
        .pay-banner strong { font-family: 'Archivo', 'Plus Jakarta Sans', sans-serif; font-stretch: 80%; font-weight: 800; font-size: 1.35rem; color: var(--color-1); font-variant-numeric: tabular-nums; }

        .pay-card { border-color: rgba(35, 115, 244, 0.45); }
        .hitung-mundur { display: inline-flex; align-items: center; gap: 8px; margin-bottom: 1rem; padding: 8px 12px; border-radius: 10px; background: #f8fafc; border: 1px solid rgba(87, 142, 245, 0.2); font-size: 0.85rem; font-weight: 600; color: #475569; }
        .hitung-mundur b { font-family: 'Archivo', 'Plus Jakarta Sans', sans-serif; font-stretch: 80%; font-weight: 800; font-size: 1.15rem; font-variant-numeric: tabular-nums; color: #0f172a; letter-spacing: 0.02em; }
        .hitung-mundur.mendesak, .hitung-mundur.habis { background: #fef2f2; border-color: #fecaca; }
        .hitung-mundur.mendesak b, .hitung-mundur.habis b { color: #b91c1c; }
        .bank-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; text-align: center; }
        .bank-box img.qr { max-width: 150px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 8px; }
        .rek { font-size: 1.7rem; letter-spacing: 0.04em; margin: 6px 0 0; line-height: 1.1; }
        .field-label { display: block; font-size: 0.85rem; font-weight: 700; color: #334155; margin-bottom: 0.4rem; }
        .form-control { background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; padding: 0.6rem 0.9rem; font-weight: 600; transition: 0.3s; }
        .form-control:focus { background: #ffffff; border-color: var(--color-2); box-shadow: 0 0 0 4px rgba(101, 208, 244, 0.3); }
        .btn-grad-primary { background: var(--grad-primary); color: white; border-radius: 50px; font-weight: 700; box-shadow: 0 4px 15px rgba(35, 115, 244, 0.3); border: none; transition: 0.3s; }
        .btn-grad-primary:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(35, 115, 244, 0.5); color: white; }

        .timeline { position: relative; padding-left: 34px; }
        .timeline::before { content: ''; position: absolute; left: 7px; top: 4px; bottom: 4px; width: 12px; color: rgba(35, 115, 244, 0.45); border-left: 1px solid currentColor;
            background:
                repeating-linear-gradient(0deg, currentColor 0 1px, transparent 1px 10px) left center / 6px 100% no-repeat,
                repeating-linear-gradient(0deg, currentColor 0 1px, transparent 1px 50px) left center / 12px 100% no-repeat; }
        .timeline-item { position: relative; padding-bottom: 22px; }
        .timeline-item:last-child { padding-bottom: 0; }
        .timeline-item::before { content: ''; position: absolute; left: -33px; top: 3px; width: 14px; height: 14px; border-radius: 50%; background: #93c5fd; border: 2px solid #ffffff; box-shadow: 0 0 0 1px rgba(35, 115, 244, 0.35); }
        .timeline-item:last-child::before { background: var(--color-1); box-shadow: 0 0 0 4px rgba(35, 115, 244, 0.2); }
        .timeline-date { font-size: 0.75rem; font-weight: 600; color: #64748b; margin-bottom: 3px; font-variant-numeric: tabular-nums; }
        .timeline-title { font-weight: 800; font-size: 0.98rem; margin: 0 0 2px; text-transform: capitalize; }
        .timeline-note { font-size: 0.82rem; font-weight: 500; color: #475569; margin: 0; line-height: 1.45; }

        input[type="file"] { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        .floating-wa { position: fixed; bottom: 25px; right: 25px; background: linear-gradient(135deg, #22c55e, #15803d); color: white; border-radius: 50px; padding: 14px 24px; box-shadow: 0 8px 25px rgba(34,197,94,0.4); z-index: 2147483647; font-weight: 700; text-decoration: none; display: flex; align-items: center; gap: 10px; transition: 0.3s; }
        .floating-wa:hover { transform: translateY(-4px) scale(1.05); color: white; box-shadow: 0 12px 30px rgba(34,197,94,0.6); }

        @media (max-width: 991.98px) {
            .pay-banner { display: flex; }
            .total-angka { font-size: 1.7rem; }
        }
        @media (max-width: 767.98px) {
            .card-glass { border-radius: 14px; }
            .card-glass.p-4 { padding: 1.1rem !important; }
            .page-head { gap: 14px; }
            .item-head { flex-wrap: wrap; }
            .item-sub { margin-left: 0; text-align: left; width: 100%; }
            .spek { gap: 8px; }
            .spek > div { padding: 9px 10px; }
        }
        @media (max-width: 340px) {
            .spek { grid-template-columns: 1fr; }
        }
        @media (min-width: 992px) and (max-height: 700px) {
            .floating-wa { width: 52px; height: 52px; padding: 0; justify-content: center; }
            .floating-wa span { display: none !important; }
        }
        @media (prefers-reduced-motion: reduce) {
            * { transition: none !important; animation: none !important; }
        }
    </style>
</head>
<body>

    <div id="page-loader">
        <div class="loader-box">
            <div class="loader-mark">RASTER <b>GRAFIK</b></div>
            <div class="loader-bar" aria-hidden="true"></div>
        </div>
    </div>

    <div class="bg-shape1"></div><div class="bg-shape2"></div>

    <nav class="navbar navbar-expand-lg py-3 sticky-top">
        <div class="container d-flex align-items-center justify-content-between">
            <a href="dashboard_pelanggan.php" class="btn btn-nav btn-light bg-white rounded-pill btn-sm px-4 fw-bold shadow-sm border" style="color: var(--color-1);"><i class="bi bi-arrow-left me-2"></i>Kembali</a>
        </div>
    </nav>

    <div class="container py-4 pb-5">
        <div class="page-head mb-3">
            <h1 class="page-title m-0">Detail pesanan</h1>
            <div class="ruler" aria-hidden="true"></div>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2 mb-4">
            <span class="invoice-tag"><i class="bi bi-upc-scan"></i><?= htmlspecialchars($pesanan['nomor_invoice']); ?></span>
            <span class="chip <?= kelasStatus($pesanan['status_pembayaran']); ?>"><i class="bi bi-wallet2"></i><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $pesanan['status_pembayaran']))); ?></span>
            <?php if (!empty($pesanan['status_pesanan'])): ?>
                <span class="chip <?= kelasStatus($pesanan['status_pesanan']); ?>"><i class="bi bi-box-seam"></i><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $pesanan['status_pesanan']))); ?></span>
            <?php endif; ?>
        </div>

        <?php if ($belum_bayar): ?>
            <a href="#pembayaran" class="pay-banner">
                <span><small>Menunggu pembayaran</small><strong><?= rupiah($pesanan['total_tagihan']); ?></strong></span>
                <span class="btn btn-grad-primary btn-sm px-3">Bayar sekarang</span>
            </a>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-12 col-lg-7">
                <div class="card-glass p-4 p-md-5">
                    <div class="d-flex align-items-center justify-content-between mb-4">
                        <h2 class="sect-title">Rincian pesanan</h2>
                        <span class="text-muted small fw-bold"><?= count($daftar_item); ?> produk</span>
                    </div>

                    <?php foreach ($daftar_item as $indeks => $item):
                        $mentah = (string) ($item['gambar_katalog'] ?? '');
                        $dec = json_decode($mentah, true);
                        $thumb = is_array($dec) ? ($dec[0] ?? '') : $mentah;
                        $img_src = (strpos(trim($thumb), 'http') === 0) ? trim($thumb) : 'public/uploads/produk/' . trim($thumb);
                        $meteran = ($item['tipe_harga'] == 'meteran');
                        $subtotal_item = $item['subtotal'] + $item['biaya_desain_custom'];

                        $berkas_mentah = trim((string) ($item['file_desain'] ?? ''));
                        $daftar_berkas = [];
                        if ($berkas_mentah !== '') {
                            $dec_berkas = json_decode($berkas_mentah, true);
                            $potongan = is_array($dec_berkas) ? $dec_berkas : explode(',', $berkas_mentah);
                            foreach ($potongan as $b) {
                                $b = trim((string) $b);
                                if ($b !== '') { $daftar_berkas[] = $b; }
                            }
                        }
                    ?>
                        <article class="item">
                            <div class="item-head">
                                <img src="<?= htmlspecialchars($img_src); ?>" class="item-thumb" alt="<?= htmlspecialchars($item['nama_produk']); ?>" onerror="this.onerror=null;this.src='https://via.placeholder.com/100/f1f5f9/0f172a?text=No+Img'">
                                <div>
                                    <?php if (count($daftar_item) > 1): ?><div class="item-no">Item <?= $indeks + 1; ?> dari <?= count($daftar_item); ?></div><?php endif; ?>
                                    <h3 class="item-name"><?= htmlspecialchars($item['nama_produk']); ?></h3>
                                </div>
                                <div class="item-sub"><?= rupiah($subtotal_item); ?></div>
                            </div>

                            <dl class="spek">
                                <div>
                                    <dt>Ukuran</dt>
                                    <dd><?= $meteran ? htmlspecialchars($item['panjang']) . ' m &times; ' . htmlspecialchars($item['lebar']) . ' m' : 'Satuan (pcs)'; ?></dd>
                                </div>
                                <div>
                                    <dt>Jumlah cetak</dt>
                                    <dd><?= intval($item['jumlah'] ?? ($item['qty'] ?? 1)); ?></dd>
                                </div>
                                <?php foreach ($item['_spek'] as $kategori => $nilai): ?>
                                    <div>
                                        <dt><?= htmlspecialchars($kategori); ?></dt>
                                        <dd><?= htmlspecialchars($nilai); ?></dd>
                                    </div>
                                <?php endforeach; ?>
                                <div>
                                    <dt>Desain</dt>
                                    <dd><?= ($item['opsi_desain'] == 'custom_desain') ? 'Request custom' : 'Desain mandiri'; ?></dd>
                                </div>
                                <div>
                                    <dt>File desain</dt>
                                    <dd>
                                        <?php if (!empty($daftar_berkas)): ?>
                                            <span class="text-primary"><i class="bi bi-file-earmark-check me-1"></i><?= count($daftar_berkas); ?> file terlampir</span>
                                        <?php else: ?>
                                            <span class="text-muted">Tidak ada file</span>
                                        <?php endif; ?>
                                    </dd>
                                </div>
                            </dl>

                            <?php if (!empty($daftar_berkas)): ?>
                                <div class="desain-box">
                                    <strong>Lampiran file desain</strong>
                                    <div class="desain-grid">
                                        <?php foreach ($daftar_berkas as $nama_file):
                                            $url_file = (strpos($nama_file, 'public/') === 0 || strpos($nama_file, 'http') === 0)
                                                ? $nama_file
                                                : 'public/uploads/file_desain/' . $nama_file;
                                            $ext_file = strtolower(pathinfo($nama_file, PATHINFO_EXTENSION));
                                            $adalah_gambar = in_array($ext_file, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true);
                                            $nama_pendek = basename($nama_file);
                                            $ikon = 'bi-file-earmark-richtext';
                                            if ($ext_file === 'pdf') { $ikon = 'bi-file-earmark-pdf'; }
                                            elseif (in_array($ext_file, ['zip', 'rar'], true)) { $ikon = 'bi-file-earmark-zip'; }
                                        ?>
                                            <?php if ($adalah_gambar): ?>
                                                <button type="button" class="desain-card p-0 text-start btn-preview-desain" data-src="<?= htmlspecialchars($url_file); ?>" data-nama="<?= htmlspecialchars($nama_pendek); ?>">
                                                    <div class="desain-thumb-wrap">
                                                        <img src="<?= htmlspecialchars($url_file); ?>" alt="<?= htmlspecialchars($nama_pendek); ?>" loading="lazy">
                                                        <span class="desain-ext"><?= htmlspecialchars($ext_file); ?></span>
                                                    </div>
                                                    <div class="desain-meta">
                                                        <span class="desain-name" title="<?= htmlspecialchars($nama_pendek); ?>"><?= htmlspecialchars($nama_pendek); ?></span>
                                                        <span class="desain-act"><i class="bi bi-eye"></i></span>
                                                    </div>
                                                </button>
                                            <?php else: ?>
                                                <a href="<?= htmlspecialchars($url_file); ?>" target="_blank" rel="noopener" class="desain-card">
                                                    <div class="desain-thumb-wrap">
                                                        <i class="bi <?= $ikon; ?> desain-icon"></i>
                                                        <span class="desain-ext"><?= htmlspecialchars($ext_file ?: 'file'); ?></span>
                                                    </div>
                                                    <div class="desain-meta">
                                                        <span class="desain-name" title="<?= htmlspecialchars($nama_pendek); ?>"><?= htmlspecialchars($nama_pendek); ?></span>
                                                        <span class="desain-act"><i class="bi bi-box-arrow-up-right"></i></span>
                                                    </div>
                                                </a>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <?php if (!empty($item['_catatan'])): ?>
                                <div class="catatan-box">
                                    <strong>Catatan</strong>
                                    <?= nl2br(htmlspecialchars(implode("\n", $item['_catatan']))); ?>
                                </div>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>

                    <div class="kirim-box">
                        <strong>Pengiriman</strong>
                        <span class="fw-bold"><i class="bi bi-truck me-1"></i><?= htmlspecialchars($label_pengiriman); ?></span>
                        <?php if ($alamat_teks !== ''): ?>
                            <div class="mt-1 fw-medium"><?= nl2br(htmlspecialchars($alamat_teks)); ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="sum">
                        <div class="sum-row"><span>Subtotal produk</span><span><?= rupiah($total_subtotal); ?></span></div>
                        <div class="sum-row"><span>Biaya desain custom</span><span><?= rupiah($total_biaya_desain); ?></span></div>
                        <div class="sum-total">
                            <span>Total tagihan</span>
                            <span class="total-angka"><?= rupiah($pesanan['total_tagihan']); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12 col-lg-5">
                <?php if ($belum_bayar): ?>
                    <div class="card-glass pay-card p-4 mb-4" id="pembayaran">
                        <h2 class="sect-title mb-1">Selesaikan pembayaran</h2>
                        <p class="text-muted small fw-medium mb-3">Total <strong class="text-dark"><?= rupiah($pesanan['total_tagihan']); ?></strong></p>

                        <?php if ($bisa_hitung_mundur): ?>
                            <div class="hitung-mundur" data-sisa="<?= max(intval($pesanan['sisa_detik']), 0); ?>"><i class="bi bi-clock"></i><span class="hm-label">Bayar dalam</span><b class="hm-waktu">--:--:--</b></div>
                        <?php endif; ?>

                        <div class="bank-box mb-4">
                            <?php if ($metode_pembayaran == 'qris'): ?>
                                <span class="chip chip-info mb-2"><i class="bi bi-qr-code-scan"></i>QRIS</span>
                                <p class="small text-muted fw-medium mb-2">Scan dengan GoPay, OVO, DANA, ShopeePay, atau m-Banking.</p>
                                <img src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=RasterGrafik-<?= urlencode($pesanan['nomor_invoice']); ?>" class="img-fluid qr mb-2" alt="QRIS Raster Grafik">
                                <small class="d-block fw-bold">a.n PT Raster Grafik Indonesia</small>
                            <?php elseif ($metode_pembayaran == 'bca'): ?>
                                <span class="chip chip-info mb-2"><i class="bi bi-bank"></i>Transfer Bank BCA</span>
                                <div class="mt-2">
                                    <img src="public/images/logo-bca.svg" style="height: 32px; width: auto;" class="mb-2" alt="Bank BCA">
                                    <div class="rek">123 456 7890</div>
                                    <span class="small text-muted fw-medium">a.n PT Raster Grafik Indonesia</span>
                                </div>
                            <?php elseif ($metode_pembayaran == 'bri'): ?>
                                <span class="chip chip-info mb-2"><i class="bi bi-bank"></i>Transfer Bank BRI</span>
                                <div class="mt-2">
                                    <img src="data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 120 40'><rect width='120' height='40' rx='6' fill='%2300529C'/><text x='20' y='28' font-family='Arial, sans-serif' font-weight='900' font-style='italic' font-size='24' fill='%23ffffff' letter-spacing='1'>BRI</text></svg>" height="28" class="mb-2" alt="BRI">
                                    <div class="rek">0987 6543 2109 876</div>
                                    <span class="small text-muted fw-medium">a.n PT Raster Grafik Indonesia</span>
                                </div>
                            <?php elseif ($metode_pembayaran == 'mandiri'): ?>
                                <span class="chip chip-info mb-2"><i class="bi bi-bank"></i>Transfer Bank Mandiri</span>
                                <div class="mt-2">
                                    <img src="public/images/logo-mandiri.svg" style="height: 36px; width: auto;" class="mb-2" alt="Bank Mandiri">
                                    <div class="rek">1234 5678 9012 345</div>
                                    <span class="small text-muted fw-medium">a.n PT Raster Grafik Indonesia</span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <form action="" method="POST" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label class="field-label" for="bukti_bayar"><i class="bi bi-cloud-upload me-1"></i>Upload bukti transfer</label>
                                <input type="file" name="bukti_bayar" id="bukti_bayar" class="form-control" accept="image/*,application/pdf" required>
                            </div>
                            <button type="submit" name="upload_bukti" class="btn btn-grad-primary w-100 py-3">Kirim bukti pembayaran</button>
                        </form>
                    </div>
                <?php elseif ($dibatalkan): ?>
                    <div class="card-glass p-4 mb-4">
                        <span class="chip chip-bad mb-2"><i class="bi bi-x-circle"></i>Pesanan dibatalkan</span>
                        <p class="small fw-medium text-muted mb-0"><?= ($pesanan['status_pembayaran'] == 'kedaluwarsa') ? 'Batas waktu pembayaran 24 jam telah terlewati, jadi pesanan ini dibatalkan otomatis.' : 'Pesanan ini sudah dibatalkan dan tidak dapat dibayar.'; ?></p>
                    </div>
                <?php elseif ($pesanan['status_pembayaran'] == 'menunggu_verifikasi'): ?>
                    <div class="card-glass p-4 mb-4">
                        <span class="chip chip-wait mb-2"><i class="bi bi-hourglass-split"></i>Menunggu verifikasi</span>
                        <p class="small fw-medium text-muted mb-0">Bukti pembayaran Anda sudah kami terima dan sedang diverifikasi oleh admin.</p>
                    </div>
                <?php endif; ?>

                <div class="card-glass p-4">
                    <h2 class="sect-title mb-4">Live tracking</h2>
                    <div class="timeline">
                        <?php while ($riwayat = mysqli_fetch_assoc($query_riwayat)): ?>
                            <div class="timeline-item">
                                <div class="timeline-date"><?= date('d M Y, H:i', strtotime($riwayat['waktu_update'])); ?></div>
                                <h3 class="timeline-title"><?= htmlspecialchars(str_replace('_', ' ', $riwayat['status'])); ?></h3>
                                <p class="timeline-note"><?= htmlspecialchars($riwayat['keterangan']); ?></p>
                            </div>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modalPreviewDesain" tabindex="-1" aria-labelledby="modalPreviewLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold fs-6 text-truncate" id="modalPreviewLabel">Preview Desain</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body text-center bg-light p-3">
                    <img id="modalPreviewImg" src="" alt="Preview file desain" class="img-fluid rounded" style="max-height: 70vh;">
                </div>
                <div class="modal-footer border-top justify-content-between">
                    <a id="modalPreviewBuka" href="#" target="_blank" rel="noopener" class="btn btn-light border btn-sm fw-bold rounded-pill px-3"><i class="bi bi-box-arrow-up-right me-1"></i>Buka ukuran penuh</a>
                    <a id="modalPreviewUnduh" href="#" download class="btn btn-grad-primary btn-sm px-3"><i class="bi bi-download me-1"></i>Unduh file</a>
                </div>
            </div>
        </div>
    </div>

    <a href="https://wa.me/6281234567890?text=Halo%20Admin..." class="floating-wa" target="_blank"><i class="bi bi-whatsapp fs-4"></i><span class="d-none d-md-inline">Chat Admin</span></a>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        window.addEventListener('load', function () {
            const loader = document.getElementById('page-loader');
            if (loader) { loader.classList.add('fade-out'); }
        });

        window.addEventListener('pageshow', function (e) {
            const loader = document.getElementById('page-loader');
            if (e.persisted && loader) { loader.classList.add('fade-out'); }
        });

        document.addEventListener('DOMContentLoaded', function () {
            const daftar = document.querySelectorAll('.hitung-mundur');
            if (daftar.length) {
                const mulai = Date.now();
                daftar.forEach(function (el) { el.dataset.batas = mulai + parseInt(el.dataset.sisa, 10) * 1000; });
                const dua = function (n) { return String(n).padStart(2, '0'); };
                const muatUlangSekali = function () {
                    const terakhir = parseInt(sessionStorage.getItem('muatUlangHitungMundur') || '0', 10);
                    if (Date.now() - terakhir > 30000) {
                        sessionStorage.setItem('muatUlangHitungMundur', String(Date.now()));
                        setTimeout(function () { location.reload(); }, 1500);
                    }
                };
                const tick = function () {
                    const sekarang = Date.now();
                    daftar.forEach(function (el) {
                        const sisa = Math.max(0, Math.floor((parseInt(el.dataset.batas, 10) - sekarang) / 1000));
                        const waktu = el.querySelector('.hm-waktu');
                        if (sisa <= 0) {
                            el.classList.add('habis');
                            el.querySelector('.hm-label').textContent = 'Waktu pembayaran';
                            waktu.textContent = 'habis';
                            muatUlangSekali();
                            return;
                        }
                        waktu.textContent = dua(Math.floor(sisa / 3600)) + ':' + dua(Math.floor((sisa % 3600) / 60)) + ':' + dua(sisa % 60);
                        el.classList.toggle('mendesak', sisa < 3600);
                    });
                };
                tick();
                setInterval(tick, 1000);
            }

            const loader = document.getElementById('page-loader');
            document.querySelectorAll('a[href]:not([target="_blank"]):not([href^="#"]):not([href^="javascript"]):not([download])').forEach(function (link) {
                link.addEventListener('click', function (e) {
                    if (e.ctrlKey || e.metaKey) { return; }
                    if (loader) { loader.classList.remove('fade-out'); }
                });
            });
            document.querySelectorAll('form').forEach(function (form) {
                form.addEventListener('submit', function () {
                    if (loader) { loader.classList.remove('fade-out'); }
                });
            });

            const modalEl = document.getElementById('modalPreviewDesain');
            if (modalEl && typeof bootstrap !== 'undefined') {
                const modalPreview = new bootstrap.Modal(modalEl);
                const imgEl = document.getElementById('modalPreviewImg');
                const labelEl = document.getElementById('modalPreviewLabel');
                const bukaEl = document.getElementById('modalPreviewBuka');
                const unduhEl = document.getElementById('modalPreviewUnduh');

                document.querySelectorAll('.btn-preview-desain').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        const src = btn.getAttribute('data-src') || '';
                        const nama = btn.getAttribute('data-nama') || 'Preview Desain';
                        imgEl.src = src;
                        labelEl.textContent = nama;
                        bukaEl.href = src;
                        unduhEl.href = src;
                        unduhEl.setAttribute('download', nama);
                        modalPreview.show();
                    });
                });
            }
        });
    </script>
</body>
</html>