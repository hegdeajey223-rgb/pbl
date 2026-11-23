@echo off
setlocal

set "PHP=C:\xampp\php\php.exe"
set "PROJECT=C:\Users\ajey H R\OneDrive\Documents\Desktop\scholar ship portal info"
set "URL=http://127.0.0.1:8000/"

if not exist "%PHP%" (
    echo PHP was not found at "%PHP%".
    echo Install XAMPP or update this launcher with the PHP location.
    pause
    exit /b 1
)

powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "$env:ADMIN_PASSWORD = [Environment]::GetEnvironmentVariable('ADMIN_PASSWORD','User'); $listener = Get-NetTCPConnection -LocalPort 8000 -State Listen -ErrorAction SilentlyContinue; if (-not $listener) { Start-Process -FilePath '%PHP%' -ArgumentList @('-S','127.0.0.1:8000','-t','%PROJECT%') -WorkingDirectory '%PROJECT%' }; Start-Sleep -Seconds 2; Start-Process '%URL%'"

endlocal
