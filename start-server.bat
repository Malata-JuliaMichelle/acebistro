@echo off
cd /d "%~dp0"
echo Starting Ace Bistro SCMS Backend at http://localhost:8000 ...
echo Requires PostgreSQL 16+ configured in .env (run "php bin/migrate.php --scms" first).
php -d extension_dir="C:\Program Files\phide\runtimes\php\ext" -d extension=sodium -d extension=pdo_pgsql -d extension=pgsql -S localhost:8000 -t public public/index.php
