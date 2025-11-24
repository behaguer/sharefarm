@echo off
REM Batch file to run the ticker update script using Python
REM This will find and use the appropriate Python installation

echo ========================================
echo RUNNING TICKER DATA UPDATE
echo ========================================

REM Try different Python commands
py run_all_tickers.py
if %errorlevel% == 0 goto :success

python run_all_tickers.py  
if %errorlevel% == 0 goto :success

python3 run_all_tickers.py
if %errorlevel% == 0 goto :success

echo [ERROR] Could not find Python installation
echo Please make sure Python is installed and accessible
pause
exit /b 1

:success
echo.
echo ========================================
echo TICKER UPDATE COMPLETED
echo ========================================
pause