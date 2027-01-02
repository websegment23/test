<?php
declare(strict_types=1);
if (session_status() !== PHP_SESSION_ACTIVE) {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['httponly'=>true, 'secure'=>$https, 'samesite'=>'Strict']);
    session_start();
}
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function diffHtml(string $patch): string {
    if ($patch === '') return '<span class="muted">Текстовый diff недоступен: возможно, файл бинарный, слишком большой или GitHub не предоставил текстовое содержимое.</span>';
    $patch = substr($patch, 0, 30000);
    $lines = explode("\n", $patch);
    $truncated = count($lines) > 600;
    if ($truncated) $lines = array_slice($lines, 0, 600);
    $html = '';
    foreach ($lines as $line) {
        $class = str_starts_with($line, '+') && !str_starts_with($line, '+++') ? 'diff-add' : (str_starts_with($line, '-') && !str_starts_with($line, '---') ? 'diff-del' : (str_starts_with($line, '@@') ? 'diff-hunk' : ''));
        $html .= '<span' . ($class !== '' ? ' class="' . $class . '"' : '') . '>' . h($line) . "</span>\n";
    }
    if ($truncated || strlen($patch) >= 30000) $html .= '<span class="muted">… показана только часть diff для ограничения размера.</span>';
    return $html;
}
if (empty($_SESSION['auth'])) { header('Location: ./'); exit; }
$changes = $_SESSION['changes'] ?? [];
$branch = (string)($_SESSION['changes_branch'] ?? '');
?><!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Изменения — Игромир Deploy</title>
<style>
:root{color-scheme:dark;font-family:Inter,system-ui,Arial,sans-serif;background:#101522;color:#edf1fa}*{box-sizing:border-box}body{margin:0;padding:28px 16px;background:radial-gradient(circle at 15% 0,#243456 0,transparent 36%),#101522}.wrap{max-width:980px;margin:auto}.top,.panel{background:#192235;border:1px solid #2d3b55;border-radius:16px;padding:20px;margin-bottom:16px}.top{display:flex;justify-content:space-between;align-items:center;gap:12px}h1{font-size:22px;margin:0}h2{font-size:17px;margin:0 0 14px}.muted{color:#9eabc2;font-size:13px}.btn{display:inline-block;border:0;border-radius:9px;padding:11px 16px;background:#7564dc;color:white;font-weight:650;text-decoration:none}.file{padding:14px 0;border-bottom:1px solid #2d3b55}.file:last-child{border:0}.file code{overflow-wrap:anywhere;color:#e1e8f7}.diff{margin-top:10px;overflow:auto;max-height:560px;background:#0d1421;border:1px solid #34435e;border-radius:8px;padding:10px;font:12px/1.5 ui-monospace,SFMono-Regular,Consolas,monospace;white-space:pre}.diff-add{display:block;background:#123b32;color:#a8f0d7}.diff-del{display:block;background:#48252d;color:#ffc0c8}.diff-hunk{display:block;color:#a89cff}
</style></head><body><main class="wrap"><header class="top"><div><h1>Игромир · Изменения</h1><div class="muted">Ветка: <?=h($branch!==''?$branch:'не выбрана')?> · файлов: <?=count($changes)?></div></div><a class="btn" href="./">Вернуться к публикации</a></header>
<?php if (!$changes): ?><section class="panel"><p>Сейчас нет сохранённого списка изменений. Вернитесь на главную страницу и выполните проверку GitHub.</p></section><?php else: foreach($changes as $f): ?><section class="panel"><h2><?=h((string)$f['path'])?></h2><div class="muted">+<?= (int)($f['additions']??0) ?> / −<?= (int)($f['deletions']??0) ?> строк · <?=h((string)$f['status'])?></div><pre class="diff"><?=diffHtml((string)($f['patch']??''))?></pre></section><?php endforeach; endif; ?>
</main></body></html>
