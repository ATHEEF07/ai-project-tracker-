@echo off
cd /d "%~dp0"
echo Starting AI Project Tracker at http://localhost:8000 ...
echo Keep this window open while using the website.
start "" "http://localhost:8000"
C:\xampp\php\php.exe -d extension=pdo_odbc -S localhost:8000
pause
