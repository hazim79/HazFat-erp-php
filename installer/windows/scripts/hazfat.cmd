@echo off
rem HazFat ERP maintenance commands, e.g.:  hazfat hazfat:backup-all   |   hazfat hazfat:demo
"%~dp0..\php\php.exe" "%~dp0..\app\artisan" %*
