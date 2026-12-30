@echo off
setlocal DisableDelayedExpansion
"%~dp0bin\php.exe" -n "%~dp0launcher.php" manage-target %*
exit /b %ERRORLEVEL%
