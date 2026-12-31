@echo off
setlocal DisableDelayedExpansion
"%~dp0host-tools\bin\php.exe" -n "%~dp0host-tools\launcher.php" "%~n0" %*
exit /b %ERRORLEVEL%
