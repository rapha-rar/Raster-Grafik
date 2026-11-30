<?php
function batalkanPesananKedaluwarsa($koneksi)
{
    $hasil = mysqli_query($koneksi, "SELECT id_pesanan, id_user FROM pesanan WHERE status_pembayaran = 'belum_bayar' AND status_pesanan = 'pending' AND waktu_pesan < (NOW() - INTERVAL 24 HOUR)");
    $daftar = [];
    while ($baris = mysqli_fetch_assoc($hasil)) {
        $daftar[] = ['id' => intval($baris['id_pesanan']), 'user' => intval($baris['id_user'])];
    }
    if (empty($daftar)) { return 0; }

    $ids = implode(',', array_column($daftar, 'id'));
    mysqli_query($koneksi, "UPDATE pesanan SET status_pesanan = 'dibatalkan', status_pembayaran = 'kedaluwarsa' WHERE id_pesanan IN ($ids) AND status_pembayaran = 'belum_bayar' AND status_pesanan = 'pending'");

    foreach ($daftar as $pesanan) {
        try {
            mysqli_query($koneksi, "INSERT INTO riwayat_status (id_pesanan, status, keterangan, diupdate_oleh) VALUES (" . $pesanan['id'] . ", 'Dibatalkan', 'Pesanan dibatalkan otomatis karena melewati batas waktu pembayaran 24 jam.', " . $pesanan['user'] . ")");
        } catch (Throwable $e) {
        }
    }
    return count($daftar);
}