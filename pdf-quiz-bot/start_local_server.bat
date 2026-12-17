@echo off
title PDF Quest Local Server (http://localhost:8000)
echo ============================================================
echo   MENJALANKAN SERVER LOKAL PHP DI http://localhost:8000
echo   (Pastikan service MySQL di XAMPP / Laragon sudah berjalan)
echo   Tekan Ctrl+C untuk menghentikan server.
echo ============================================================
start "" http://localhost:8000
php -S localhost:8000
