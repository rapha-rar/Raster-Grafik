<?php
session_start();
require_once 'config/database.php';
if (!isset($_SESSION['id_user']) || $_SESSION['role'] !== 'pelanggan') { header("Location: login.php"); exit(); }

$id_user = intval($_SESSION['id_user']);

require_once 'batalkan_kedaluwarsa.php';
batalkanPesananKedaluwarsa($koneksi);

if (isset($_POST['batalkan_pesanan'])) {
    $id_batal = intval($_POST['id_pesanan'] ?? 0);
    $cek = mysqli_query($koneksi, "SELECT id_pesanan FROM pesanan WHERE id_pesanan = $id_batal AND id_user = $id_user AND status_pembayaran = 'belum_bayar' AND status_pesanan = 'pending'");
    if (mysqli_num_rows($cek) === 1) {
        mysqli_query($koneksi, "UPDATE pesanan SET status_pesanan = 'dibatalkan' WHERE id_pesanan = $id_batal AND id_user = $id_user");
        try {
            mysqli_query($koneksi, "INSERT INTO riwayat_status (id_pesanan, status, keterangan, diupdate_oleh) VALUES ($id_batal, 'Dibatalkan', 'Pesanan dibatalkan oleh pelanggan sebelum pembayaran.', $id_user)");
        } catch (Throwable $e) {
        }
        echo "<script>alert('Pesanan berhasil dibatalkan.'); window.location='dashboard_pelanggan.php';</script>";
    } else {
        echo "<script>alert('Pesanan ini tidak dapat dibatalkan.'); window.location='dashboard_pelanggan.php';</script>";
    }
    exit();
}

$query_pesanan = mysqli_query($koneksi, "SELECT *, TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(waktu_pesan, INTERVAL 24 HOUR)) AS sisa_detik FROM pesanan WHERE id_user = $id_user ORDER BY waktu_pesan DESC");
$user = mysqli_fetch_assoc(mysqli_query($koneksi, "SELECT * FROM users WHERE id_user = $id_user"));
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Pelanggan - Raster Grafik</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Archivo:wdth,wght@75..100,700..900&family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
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
            position: relative; overflow-x: hidden;
        }
        
        .bg-shape1 { position: fixed; top: -10%; left: -10%; width: max(350px, 45vw); height: max(350px, 45vw); border-radius: 50%; background: var(--color-1); filter: blur(120px); opacity: 0.15; z-index: -1; }
        .bg-shape2 { position: fixed; bottom: -10%; right: -10%; width: max(400px, 50vw); height: max(400px, 50vw); border-radius: 50%; background: var(--color-3); filter: blur(120px); opacity: 0.18; z-index: -1; }

        .navbar { background: rgba(255, 255, 255, 0.85) !important; backdrop-filter: blur(25px); border-bottom: 1px solid rgba(226, 232, 240, 0.8); }
        .navbar > .container { min-height: 52px; }
        /* Huruf judul: sempit tebal ala spanduk (sama dengan index.php) */
        .page-title { font-family: 'Archivo', 'Plus Jakarta Sans', sans-serif; font-stretch: 80%; font-weight: 800; letter-spacing: -0.01em; font-size: clamp(1.6rem, 3.2vw, 2.2rem); line-height: 1; color: #0f172a; }
        .page-head { display: flex; align-items: flex-end; gap: 24px; }
        .ruler { flex: 1; height: 12px; margin-bottom: 4px; pointer-events: none; color: rgba(35, 115, 244, 0.4);
            background:
                repeating-linear-gradient(90deg, currentColor 0 1px, transparent 1px 10px) left bottom / 100% 6px no-repeat,
                repeating-linear-gradient(90deg, currentColor 0 1px, transparent 1px 50px) left bottom / 100% 12px no-repeat; }
        .card-glass { background: #ffffff; border: 1px solid rgba(87, 142, 245, 0.2); box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04); border-radius: 16px; overflow: hidden; }
        .btn-grad-primary { background: var(--grad-primary); color: white; border: none; border-radius: 50px; font-weight: 700; box-shadow: 0 4px 15px rgba(35, 115, 244, 0.3); transition: 0.3s; }
        .btn-grad-primary:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(35, 115, 244, 0.5); color: white; }
        /* Animasi tombol header (sama dengan ikon keranjang di index.php) */
        .btn-nav { transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); }
        .btn-nav:hover, .btn-nav:focus-visible, .btn-nav.show { background: var(--grad-primary) !important; color: #ffffff !important; border-color: transparent !important; transform: translateY(-3px); box-shadow: 0 8px 20px rgba(35, 115, 244, 0.35) !important; }
        .btn-nav:focus-visible { outline: 3px solid rgba(101, 208, 244, 0.6); outline-offset: 2px; }

        .floating-wa { position: fixed; bottom: 25px; right: 25px; background: linear-gradient(135deg, #22c55e, #15803d); color: white; border-radius: 50px; padding: 14px 24px; box-shadow: 0 8px 25px rgba(34,197,94,0.4); z-index: 1000; font-weight: 700; text-decoration: none; display: flex; align-items: center; gap: 10px; transition: 0.3s; }
        .floating-wa:hover { transform: translateY(-4px) scale(1.05); color: white; box-shadow: 0 12px 30px rgba(34,197,94,0.6); }
        
        .badge-soft { padding: 6px 10px; border-radius: 6px; font-weight: 700; font-size: 0.75rem; }
        .table th { background: #f8fafc; color: #475569; font-weight: 700; font-size: 0.85rem; border-bottom: 2px solid #e2e8f0; white-space: nowrap; }
        .table td { vertical-align: middle; border-bottom: 1px solid #f1f5f9; padding: 1rem 0.5rem; }
        .total-tagihan { font-variant-numeric: tabular-nums; }
        .hitung-mundur { display: inline-flex; align-items: center; gap: 6px; margin-top: 8px; font-size: 0.78rem; font-weight: 600; color: #64748b; }
        .hitung-mundur b { font-variant-numeric: tabular-nums; color: #0f172a; }
        .hitung-mundur.mendesak b, .hitung-mundur.habis b { color: #b91c1c; }
        .aksi-pesanan { display: flex; flex-wrap: wrap; gap: 8px; }
        .btn-batal { border-radius: 50px; font-weight: 700; }
        .modal-judul { font-family: 'Archivo', 'Plus Jakarta Sans', sans-serif; font-stretch: 80%; font-weight: 800; font-size: 1.6rem; line-height: 1.05; letter-spacing: -0.01em; margin: 0 0 0.75rem; }

        /* ================= RESPONSIVE ================= */
        @media (max-width: 767.98px) {
            .card-glass { border-radius: 14px; }
            .card-glass.p-4 { padding: 1rem !important; }

            /* Tabel jadi kartu per pesanan */
            .table-orders thead { display: none; }
            .table-orders tbody tr { display: grid; grid-template-columns: 1fr auto; grid-template-areas: "inv total" "bayar status" "aksi aksi"; gap: 10px 12px; padding: 14px 0; border-bottom: 1px solid #e2e8f0; }
            .table-orders tbody tr:last-child { border-bottom: 0; }
            .table-orders tbody tr td { border: 0; padding: 0; background: transparent; }
            .table-orders tbody tr td:nth-child(1) { grid-area: inv; }
            .table-orders tbody tr td:nth-child(2) { grid-area: total; text-align: right; }
            .table-orders tbody tr td:nth-child(3) { grid-area: bayar; }
            .table-orders tbody tr td:nth-child(4) { grid-area: status; justify-self: end; }
            .table-orders tbody tr td:nth-child(5) { grid-area: aksi; }
            .table-orders tbody tr td:nth-child(5) .btn { width: 100%; }
            .aksi-pesanan { flex-direction: column; }
            .table-orders tbody tr td.td-empty { grid-area: 1 / 1 / -1 / -1; }
        }

        @media (prefers-reduced-motion: reduce) {
            * { transition: none !important; }
        }
    </style>
</head>
<body>
    <div class="bg-shape1"></div><div class="bg-shape2"></div>
    <nav class="navbar navbar-expand-lg py-3 sticky-top">
        <div class="container d-flex justify-content-between">
            <a href="index.php" class="btn btn-nav btn-light bg-white rounded-pill btn-sm px-4 fw-bold shadow-sm border" style="color: var(--color-1);"><i class="bi bi-arrow-left me-2"></i>Kembali</a>
            <div class="dropdown">
                <button class="btn btn-nav btn-light bg-white rounded-pill btn-sm border fw-bold px-4 shadow-sm" data-bs-toggle="dropdown" style="color: var(--color-1);">
                    <i class="bi bi-person-circle me-2"></i> <?= htmlspecialchars($user['nama']); ?>
                </button>
                <ul class="dropdown-menu dropdown-menu-end border-0 shadow-lg rounded-4 mt-2">
                    <li><a class="dropdown-item py-2 fw-bold" href="profil_pelanggan.php"><i class="bi bi-gear text-secondary me-2"></i>Edit Profil</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item py-2 fw-bold text-danger" href="logout.php"><i class="bi bi-box-arrow-right me-2"></i>Keluar Akun</a></li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container py-4 pb-5">
        <div class="page-head mb-4">
            <h1 class="page-title m-0">Riwayat pesanan</h1>
            <div class="ruler" aria-hidden="true"></div>
        </div>
        <div class="card-glass p-4">
            <div class="table-responsive">
                <table class="table table-orders">
                    <thead><tr><th>Invoice dan tanggal</th><th>Total</th><th>Pembayaran</th><th>Status</th><th>Aksi</th></tr></thead>
                    <tbody>
                        <?php if (mysqli_num_rows($query_pesanan) == 0): ?>
                            <tr><td colspan="5" class="td-empty text-center py-5"><p class="fw-bold mb-1">Belum ada pesanan</p><p class="text-muted small mb-3">Pilih produk dari katalog. Pesanan Anda akan muncul di sini.</p><a href="index.php#katalog" class="btn btn-grad-primary btn-sm px-4">Lihat katalog</a></td></tr>
                        <?php endif; ?>
                        <?php while($row = mysqli_fetch_assoc($query_pesanan)):
                            $bisa_batal = ($row['status_pembayaran'] == 'belum_bayar' && $row['status_pesanan'] == 'pending');
                        ?>
                            <tr>
                                <td>
                                    <strong class="d-block text-dark"><?= htmlspecialchars($row['nomor_invoice']) ?></strong>
                                    <small class="text-muted fw-medium"><?= date('d M Y, H:i', strtotime($row['waktu_pesan'])) ?></small>
                                </td>
                                <td class="fw-bold total-tagihan" style="color: var(--color-1);">Rp <?= number_format($row['total_tagihan'],0,',','.') ?></td>
                                <td>
                                    <?php if($row['status_pesanan'] == 'dibatalkan' && $row['status_pembayaran'] == 'belum_bayar'): ?>
                                        <span class="badge bg-secondary bg-opacity-25 text-dark border border-secondary border-opacity-50 badge-soft">Dibatalkan</span>
                                    <?php elseif($row['status_pembayaran'] == 'belum_bayar'): ?>
                                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 badge-soft">Belum Bayar</span>
                                        <?php if ($bisa_batal): ?>
                                            <div class="hitung-mundur" data-sisa="<?= max(intval($row['sisa_detik']), 0); ?>"><i class="bi bi-clock"></i><span class="hm-label">Bayar dalam</span><b class="hm-waktu">--:--:--</b></div>
                                        <?php endif; ?>
                                    <?php elseif($row['status_pembayaran'] == 'kedaluwarsa'): ?>
                                        <span class="badge bg-secondary bg-opacity-25 text-dark border border-secondary border-opacity-50 badge-soft">Kedaluwarsa</span>
                                    <?php else: ?>
                                        <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-50 badge-soft">Lunas / Menunggu</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-info bg-opacity-25 text-dark border border-info border-opacity-50 badge-soft text-capitalize"><?= htmlspecialchars(str_replace('_',' ',$row['status_pesanan'])) ?></span></td>
                                <td>
                                    <div class="aksi-pesanan">
                                        <a href="detail_pesanan.php?id=<?= intval($row['id_pesanan']) ?>" class="btn btn-grad-primary btn-sm px-4">Lihat Detail</a>
                                        <?php if ($bisa_batal): ?>
                                            <button type="button" class="btn btn-outline-danger btn-sm px-4 btn-batal" data-bs-toggle="modal" data-bs-target="#modalBatal" data-id="<?= intval($row['id_pesanan']); ?>" data-invoice="<?= htmlspecialchars($row['nomor_invoice']); ?>">Batalkan</button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <a href="https://wa.me/6281234567890?text=Halo%20Admin..." class="floating-wa" target="_blank"><i class="bi bi-whatsapp fs-4"></i><span class="d-none d-md-inline">Chat Admin</span></a>

    <div class="modal fade" id="modalBatal" tabindex="-1" aria-labelledby="judulBatal" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" class="modal-content border-0 rounded-4 shadow-lg">
                <div class="modal-body p-4">
                    <h2 class="modal-judul" id="judulBatal">Batalkan pesanan ini?</h2>
                    <p class="text-muted fw-medium mb-0">Pesanan <strong id="invoiceBatal" class="text-dark"></strong> belum dibayar dan akan dibatalkan. Tindakan ini tidak dapat diurungkan.</p>
                    <input type="hidden" name="id_pesanan" id="idBatal" value="">
                    <div class="d-flex gap-2 mt-4">
                        <button type="button" class="btn btn-light border rounded-pill fw-bold flex-fill" data-bs-dismiss="modal">Kembali</button>
                        <button type="submit" name="batalkan_pesanan" value="1" class="btn btn-danger rounded-pill fw-bold flex-fill">Ya, batalkan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('modalBatal').addEventListener('show.bs.modal', function (e) {
            const tombol = e.relatedTarget;
            document.getElementById('idBatal').value = tombol.getAttribute('data-id');
            document.getElementById('invoiceBatal').textContent = tombol.getAttribute('data-invoice');
        });

        document.addEventListener('DOMContentLoaded', function () {
            const daftar = document.querySelectorAll('.hitung-mundur');
            if (!daftar.length) { return; }
            const mulai = Date.now();
            daftar.forEach(function (el) { el.dataset.batas = mulai + parseInt(el.dataset.sisa, 10) * 1000; });
            const dua = function (n) { return String(n).padStart(2, '0'); };

            function muatUlangSekali() {
                const terakhir = parseInt(sessionStorage.getItem('muatUlangHitungMundur') || '0', 10);
                if (Date.now() - terakhir > 30000) {
                    sessionStorage.setItem('muatUlangHitungMundur', String(Date.now()));
                    setTimeout(function () { location.reload(); }, 1500);
                }
            }

            function tick() {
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
            }

            tick();
            setInterval(tick, 1000);
        });
    </script>
</body>
</html>