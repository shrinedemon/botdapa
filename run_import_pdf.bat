@echo off
title Impor 2 PDF ke MySQL - PDF Quest
echo ============================================================
echo   IMPOR PDF (300+ HALAMAN) KE DATABASE MYSQL
echo ============================================================
echo Pastikan:
echo  1. MySQL di XAMPP / Laragon sudah aktif.
echo  2. 2 file PDF sudah dicopy ke folder: uploads\pdf\
echo.
pause
php cli\import_pdf.php
echo.
pause
