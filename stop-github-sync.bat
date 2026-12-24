@echo off
powershell.exe -NoProfile -ExecutionPolicy Bypass -Command "$p='%~dp0.workbuddy\github-sync.pid'; if(Test-Path -LiteralPath $p){$id=[int](Get-Content -LiteralPath $p); Remove-Item -LiteralPath $p -Force; try{Stop-Process -Id $id -Force -ErrorAction Stop}catch{}; Write-Host 'GitHub sync stopped.'} else {Write-Host 'GitHub sync is not running.'}"
