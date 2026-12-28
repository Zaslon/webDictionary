<?php
//フッタの上に敷く、サイト情報の帯。footer.php から読み込まれる。
//中身は本体の common/config.php をそのまま読み、マークアップは本体の common/sidebar.php に合わせる。
//本体の common/lib.php は、辞書の func.php と同じ h() を定義していて読み込めない。
//検索とタグの欄は lib.php の集計が要るため出さず、代わりに本体のメニューを並べる。
$siteConfigFile = __DIR__ . '/../common/config.php';//辞書はサイト直下の/dict/に置く
if (!is_file($siteConfigFile)){
	return;
}
$siteConfig = require $siteConfigFile;
$profile = isset($siteConfig['profile']) ? $siteConfig['profile'] : array();
$linkGroups = array();
if (!empty($siteConfig['sections']['idyerin']['sidebar'])){
	foreach ($siteConfig['sections']['idyerin']['sidebar'] as $widget){
		if (is_array($widget) && $widget[0] === 'links' && !empty($widget['items'])){
			$linkGroups[] = array('title' => isset($widget['title']) ? $widget['title'] : 'リンク', 'items' => $widget['items']);
		}
	}
}
if (!empty($siteConfig['menu'])){
	$linkGroups[] = array('title' => $siteConfig['site_title'], 'items' => $siteConfig['menu']);
}
if (!$profile && !$linkGroups){
	return;
}
?>
<aside class="sidebar" aria-label="サイト情報">
<div class="sidebar__inner">
<?php if ($profile): ?>
	<section class="sidebar-profile">
		<h2>自己紹介</h2>
		<div class="sidebar-profile__head">
<?php if (!empty($profile['image'])): ?>
			<?php //名前を隣に書いているので、画像は装飾扱いにして読み上げの重複を避ける ?>
			<img class="sidebar-profile__icon" src="<?php echo h($profile['image']); ?>" alt="" width="64" height="64">
<?php endif; ?>
			<p class="sidebar-profile__name"><?php echo h(isset($profile['name']) ? $profile['name'] : ''); ?></p>
		</div>
<?php if (!empty($profile['text'])): ?>
		<p class="sidebar-profile__text"><?php echo h($profile['text']); ?></p>
<?php endif; ?>
<?php if (!empty($profile['links'])): ?>
		<ul class="dads-menu-list">
<?php foreach ($profile['links'] as $item):
	$external = preg_match('#^https?://#i', $item[1]) === 1;
	$rel = trim(($external ? 'noopener noreferrer ' : '') . (isset($item[2]) ? $item[2] : '')); ?>
			<li>
				<a class="dads-menu-list__item" data-type="standard" data-size="regular" href="<?php echo h($item[1]); ?>"<?php echo $external ? ' target="_blank"' : ''; ?><?php echo $rel !== '' ? ' rel="' . h($rel) . '"' : ''; ?>>
					<span class="dads-menu-list__label"><?php echo h($item[0]); ?><?php if ($external): ?>
						<svg class="dads-menu-list__tail-icon" width="16" height="16" role="img" aria-label="新規タブで開きます" viewBox="0 -960 960 960" fill="currentcolor"><path d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h240q17 0 28.5 11.5T480-800q0 17-11.5 28.5T440-760H200v560h560v-240q0-17 11.5-28.5T800-480q17 0 28.5 11.5T840-440v240q0 33-23.5 56.5T760-120H200Zm560-584L416-360q-11 11-28 11t-28-11q-11-11-11-28t11-28l344-344H600q-17 0-28.5-11.5T560-800q0-17 11.5-28.5T600-840h200q17 0 28.5 11.5T840-800v200q0 17-11.5 28.5T800-560q-17 0-28.5-11.5T760-600v-104Z"/></svg>
					<?php endif; ?></span>
				</a>
			</li>
<?php endforeach; ?>
		</ul>
<?php endif; ?>
	</section>
<?php endif; ?>
<?php foreach ($linkGroups as $group): ?>
	<section>
		<h2><?php echo h($group['title']); ?></h2>
		<ul class="dads-menu-list">
<?php foreach ($group['items'] as $item): $isCurrent = ($item[1] === parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)); ?>
			<li>
				<a class="dads-menu-list__item" data-type="standard" data-size="regular" href="<?php echo h($item[1]); ?>"<?php echo $isCurrent ? ' data-current aria-current="page"' : ''; ?>>
					<span class="dads-menu-list__label"><?php echo h($item[0]); ?></span>
				</a>
			</li>
<?php endforeach; ?>
		</ul>
	</section>
<?php endforeach; ?>
</div>
</aside>
