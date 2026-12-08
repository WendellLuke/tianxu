@echo off
chcp 65001 >nul
cd /d "%~dp0"

echo ============================================================
echo   天旭能源监测平台 启动
echo   主站          http://127.0.0.1:8701
echo   合作方网关    http://127.0.0.1:8702
echo ============================================================
echo.

if not exist "..\php81\php.exe" (
    echo [错误] 未找到便携 PHP：..\php81\php.exe
    pause
    exit /b 1
)

if not exist "..\partner-txnrg-bridge\public\index.php" (
    echo [错误] 未找到合作方网关目录：..\partner-txnrg-bridge
    pause
    exit /b 1
)

echo 正在启动主站 8701 ...
start "txnrg-main-8701" /b "..\php81\php.exe" -S 127.0.0.1:8701 -t public

echo 正在启动合作方网关 8702 ...
start "txnrg-bridge-8702" /b "..\php81\php.exe" -S 127.0.0.1:8702 -t "..\partner-txnrg-bridge\public"

echo.
echo 两个服务已在后台运行，仅监听本机地址。
echo   主站       http://127.0.0.1:8701/index.php
echo   合作方网关 http://127.0.0.1:8702/index.php
echo.
echo 关闭服务：在任务管理器中结束对应的 php.exe 进程，
echo           或在命令行执行 netstat -ano ^| findstr :8701 找到 PID 后 taskkill /PID ^<PID^> /F
echo.
pause
