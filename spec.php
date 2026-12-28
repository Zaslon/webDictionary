<?php
//検索仕様のページ。本文は spec.md
require_once __DIR__ . '/view.php';

header('Content-Type: text/html; charset=UTF-8');

$pageMenu = buildPageMenu('spec');
$pageHeading = '検索仕様';
require __DIR__ . '/header.php';
?>
	<div class="legend"><?php echo legendMarkdownToHtml(file_get_contents(__DIR__ . '/spec.md')); ?></div>
<?php require __DIR__ . '/footer.php'; ?>
