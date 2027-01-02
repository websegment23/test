<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function out(int $code,array $v): never { http_response_code($code); echo json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES); exit; }
$secret='CHANGE_ME_GENERATE_64_HEX_CHARACTERS';
if($_SERVER['REQUEST_METHOD']!=='POST') out(405,['ok'=>false,'error'=>'Only POST allowed']);
$auth=(string)($_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'');
if($auth===''&&function_exists('getallheaders')){
    foreach(getallheaders() as $name=>$value){if(strcasecmp((string)$name,'Authorization')===0){$auth=(string)$value;break;}}
}
if(!preg_match('/^Bearer (.+)$/',$auth,$m)||!preg_match('/^[a-f0-9]{64}$/',$secret)||!hash_equals($secret,$m[1])) out(403,['ok'=>false,'error'=>'Access denied']);
$action=(string)($_SERVER['HTTP_X_IGROMIR_ACTION']??'deploy');
$root=realpath(__DIR__); if($root===false) out(500,['ok'=>false,'error'=>'Invalid site root']);
if($action==='inspect'){
    $input=json_decode((string)file_get_contents('php://input'),true);
    $paths=$input['paths']??null;
    if(!is_array($paths)||count($paths)>300) out(400,['ok'=>false,'error'=>'Invalid paths list']);
    $files=[];
    foreach($paths as $p){
        if(!is_string($p)||$p===''||strlen($p)>500||str_contains($p,"\0")||str_starts_with($p,'/')||str_contains($p,'\\')) out(400,['ok'=>false,'error'=>'Invalid path']);
        $parts=explode('/',$p); foreach($parts as $x) if($x===''||$x==='.'||$x==='..') out(400,['ok'=>false,'error'=>'Invalid path']);
        $l=strtolower($p); foreach(['.git/','.env','config.php','storage/','vendor/','composer.lock','igromir-deploy-gateway.php'] as $x) if(str_contains($l,$x)) out(403,['ok'=>false,'error'=>'Blocked path']);
        $cur=$root; $safe=true;
        foreach(array_slice($parts,0,-1) as $part){$cur.=DIRECTORY_SEPARATOR.$part;if(is_link($cur)){$safe=false;break;}if(!is_dir($cur))break;}
        if(!$safe) out(403,['ok'=>false,'error'=>'Symlink directory blocked']);
        $dest=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$p);
        if(is_link($dest)||(file_exists($dest)&&!is_file($dest))) out(403,['ok'=>false,'error'=>'Unsafe destination']);
        $files[$p]=['exists'=>is_file($dest),'size'=>is_file($dest)?(int)filesize($dest):null];
    }
    out(200,['ok'=>true,'files'=>$files]);
}
$p=base64_decode((string)($_SERVER['HTTP_X_IGROMIR_PATH']??''),true);
if($p===false||$p===''||strlen($p)>500||str_contains($p,"\0")||str_starts_with($p,'/')||str_contains($p,'\\')) out(400,['ok'=>false,'error'=>'Invalid path']);
$parts=explode('/',$p); foreach($parts as $x) if($x===''||$x==='.'||$x==='..') out(400,['ok'=>false,'error'=>'Invalid path']);
$l=strtolower($p); foreach(['.git/','.env','config.php','storage/','vendor/','composer.lock','igromir-deploy-gateway.php'] as $x) if(str_contains($l,$x)) out(403,['ok'=>false,'error'=>'Blocked path']);
$max=10485760; if((int)($_SERVER['CONTENT_LENGTH']??0)>$max) out(413,['ok'=>false,'error'=>'File too large']);
$data=file_get_contents('php://input'); if($data===false||strlen($data)>$max) out(400,['ok'=>false,'error'=>'Cannot read body']);
$hash=(string)($_SERVER['HTTP_X_IGROMIR_SHA256']??'');
if(!preg_match('/^[a-f0-9]{64}$/',$hash)||!hash_equals($hash,hash('sha256',$data))) out(400,['ok'=>false,'error'=>'Checksum mismatch']);
if(!is_writable($root)) out(500,['ok'=>false,'error'=>'Site root not writable']);
$dest=$root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$p); $cur=$root;
foreach(array_slice($parts,0,-1) as $part){$cur.=DIRECTORY_SEPARATOR.$part;if(is_link($cur))out(403,['ok'=>false,'error'=>'Symlink directory blocked']);if(!is_dir($cur)&&!mkdir($cur,0755))out(500,['ok'=>false,'error'=>'Cannot create directory']);}
$parent=realpath(dirname($dest)); if($parent===false||!str_starts_with($parent.DIRECTORY_SEPARATOR,$root.DIRECTORY_SEPARATOR))out(403,['ok'=>false,'error'=>'Path escapes root']);
if(is_link($dest)||(file_exists($dest)&&!is_file($dest)))out(403,['ok'=>false,'error'=>'Unsafe destination']);
$store=dirname($root).DIRECTORY_SEPARATOR.'.igrokrai-private-deploy-storage';
if(!is_dir($store)&&!mkdir($store,0700))out(500,['ok'=>false,'error'=>'Cannot create backup storage']);
if(is_link($store)||!is_writable($store))out(500,['ok'=>false,'error'=>'Unsafe backup storage']);
$deny=$store.DIRECTORY_SEPARATOR.'.htaccess';if(!is_file($deny)&&file_put_contents($deny,"Require all denied\nOptions -Indexes\n",LOCK_EX)===false)out(500,['ok'=>false,'error'=>'Cannot protect backup storage']);
$backup=false;if(is_file($dest)){$bd=$store.DIRECTORY_SEPARATOR.date('Ymd-His').'-'.bin2hex(random_bytes(3)).DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$p);if(!is_dir(dirname($bd))&&!mkdir(dirname($bd),0700,true))out(500,['ok'=>false,'error'=>'Cannot create backup folder']);if(!copy($dest,$bd))out(500,['ok'=>false,'error'=>'Backup failed']);$backup=true;}
$tmp=$dest.'.igromir-tmp-'.bin2hex(random_bytes(6));if(file_put_contents($tmp,$data,LOCK_EX)===false||!rename($tmp,$dest)){@unlink($tmp);out(500,['ok'=>false,'error'=>'Write failed']);}
out(200,['ok'=>true,'path'=>$p,'bytes'=>strlen($data),'backup'=>$backup]);
?>