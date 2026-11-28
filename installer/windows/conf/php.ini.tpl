; HazFat ERP - PHP settings ({ROOT} is replaced by setup.ps1)
[PHP]
engine = On
short_open_tag = Off
expose_php = Off
max_execution_time = 300
max_input_time = 300
max_input_vars = 5000
memory_limit = 512M
error_reporting = E_ALL & ~E_DEPRECATED & ~E_STRICT
display_errors = Off
log_errors = On
error_log = "{ROOT}\app\storage\logs\php-errors.log"
post_max_size = 64M
upload_max_filesize = 64M
file_uploads = On
upload_tmp_dir = "{ROOT}\data\tmp"
sys_temp_dir = "{ROOT}\data\tmp"
allow_url_fopen = On
default_charset = "UTF-8"
extension_dir = "{ROOT}\php\ext"

extension=curl
extension=fileinfo
extension=gd
extension=intl
extension=mbstring
extension=mysqli
extension=openssl
extension=pdo_mysql
extension=sodium
extension=zip
zend_extension=opcache

[Date]
date.timezone = Asia/Baghdad

[Session]
session.save_path = "{ROOT}\data\tmp"

[opcache]
opcache.enable = 1
opcache.enable_cli = 0
opcache.memory_consumption = 128
opcache.max_accelerated_files = 20000
opcache.validate_timestamps = 1
opcache.revalidate_freq = 60
