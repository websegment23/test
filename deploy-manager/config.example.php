<?php
// Copy to config.php and fill in values. Never commit config.php.
return [
 'github_owner'=>'websegment23','github_repo'=>'playworld','github_branch'=>'main',
 'github_token'=>'PASTE_FINE_GRAINED_TOKEN_HERE',
 'gateway_url'=>'https://igrokrai.ru/igromir-deploy-gateway.php',
 'gateway_secret'=>'CHANGE_ME_GENERATE_64_HEX_CHARACTERS',
 'site_root'=>'/home/s/segment/igrokrai.ru/public_html',
 'admin_password_hash'=>'GENERATE_WITH_SETUP_GUIDE',
 'storage_dir'=>__DIR__.'/storage','max_files_per_deploy'=>100,'max_file_bytes'=>10485760,
];
