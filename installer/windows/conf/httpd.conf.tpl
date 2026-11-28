# HazFat ERP - Apache web server ({ROOT} and {PORT} are replaced by setup.ps1)
Define SRVROOT "{ROOT}/apache"
ServerRoot "${SRVROOT}"
Listen {PORT}
ServerName localhost:{PORT}
ServerTokens Prod
ServerSignature Off

LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule mime_module modules/mod_mime.so
LoadModule log_config_module modules/mod_log_config.so
LoadModule setenvif_module modules/mod_setenvif.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule headers_module modules/mod_headers.so
LoadModule filter_module modules/mod_filter.so
LoadModule deflate_module modules/mod_deflate.so
LoadModule expires_module modules/mod_expires.so

LoadModule php_module "{ROOT}/php/php8apache2_4.dll"
PHPIniDir "{ROOT}/php"
<FilesMatch "\.php$">
    SetHandler application/x-httpd-php
</FilesMatch>

# concurrent requests: enough for dozens of LAN workstations
ThreadsPerChild 100
MaxConnectionsPerChild 0
Timeout 300

DocumentRoot "{ROOT}/app/public"
<Directory />
    AllowOverride None
    Require all denied
</Directory>
<Directory "{ROOT}/app/public">
    Options -Indexes +FollowSymLinks
    AllowOverride All
    Require all granted
</Directory>
DirectoryIndex index.php

TypesConfig conf/mime.types
AddOutputFilterByType DEFLATE text/html text/css application/javascript application/json image/svg+xml
<IfModule expires_module>
    ExpiresActive On
    ExpiresByType text/css "access plus 1 day"
    ExpiresByType application/javascript "access plus 1 day"
</IfModule>

ErrorLog "logs/error.log"
LogLevel warn
LogFormat "%h %l %u %t \"%r\" %>s %b" common
CustomLog "logs/access.log" common
