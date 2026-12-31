@echo off
setlocal DisableDelayedExpansion
set "PATH=%~dp0tools\win64;%PATH%"
"%~dp0tools\win64\php.exe" -n "%~dp0scpp" %*
exit /b %ERRORLEVEL%
