@echo off
rem Runs the Genesis tests on PHP 8.3, 8.4 and 8.5 (tests/php83, tests/php84, tests/php85, tests/integration).
rem Arguments go to bin/test, e.g.:  php-tests.bat --php=8.5   php-tests.bat --suite=php84   php-tests.bat --filter=Layout
setlocal

set "REPOSITORY_ROOT=%~dp0..\..\..\"
cd /d "%REPOSITORY_ROOT%"

where php >nul 2>&1
if errorlevel 1 (
    echo ERROR: PHP was not found in PATH.
    exit /b 1
)

php bin\test %*
exit /b %errorlevel%
