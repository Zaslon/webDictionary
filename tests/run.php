<?php
//テスト実行スクリプト。プロジェクト直下で `php tests/run.php` として実行する。
require_once __DIR__ . '/../search.php';
require_once __DIR__ . '/../view.php';
require_once __DIR__ . '/../pwa.php';

$passed = 0;
$failed = 0;

//dict.php と results.php を読み込むテストは header() を呼ぶ。先に何か出力していると
//CLIでも「headers already sent」の警告になるため、結果の表示は最後までまとめて貯めておく
ob_start();

function is_same($label, $expected, $actual){
	global $passed, $failed;
	if ($expected === $actual){
		$passed++;
		return;
	}
	$failed++;
	echo "FAIL: $label\n";
	echo "  期待: ", json_encode($expected, JSON_UNESCAPED_UNICODE), "\n";
	echo "  実際: ", json_encode($actual, JSON_UNESCAPED_UNICODE), "\n";
}

function makeEntry($form, $title, array $forms, array $contents = array(), $id = 1){
	return array(
		'entry'        => array('id' => $id, 'form' => $form),
		'translations' => array(array('title' => $title, 'forms' => $forms)),
		'tags'         => array(),
		'contents'     => $contents,
		'variations'   => array(),
		'relations'    => array(),
	);
}

//////////////////////////////////////////////////
//パラメータの正規化
//////////////////////////////////////////////////

is_same('normalizeType は既知の値をそのまま返す', 'all', normalizeType('all'));
is_same('normalizeType は未知の値をbothにする', 'both', normalizeType('word; DROP'));
is_same('normalizeType はnullをbothにする', 'both', normalizeType(null));
is_same('normalizeMode は未知の値をprtにする', 'prt', normalizeMode('../../etc/passwd'));
is_same('normalizeMode は既知の値をそのまま返す', 'perf', normalizeMode('perf'));

//////////////////////////////////////////////////
//リンク生成（XSS対策）
//////////////////////////////////////////////////

$_GET = array();
is_same(
	'makeLink は属性を引用符で囲みURLエンコードする',
	'<a href="dict.php?keyBox=zere&amp;type=both&amp;mode=prt&amp;page=1">',
	makeLink('zere', 'both', 'prt', 1)
);
is_same(
	'makeLink は不正なtypeを既定値に落とし、属性を注入させない',
	'<a href="dict.php?keyBox=zere&amp;type=both&amp;mode=prt&amp;page=1">',
	makeLink('zere', 'both onmouseover=alert(1)', 'prt', 1)
);
is_same(
	'makeLink は検索語の記号をURLエンコードする',
	'<a href="dict.php?keyBox=a%26b%22%3E%3Cscript%3E&amp;type=both&amp;mode=prt&amp;page=1">',
	makeLink('a&b"><script>', 'both', 'prt', 1)
);
is_same(
	'makeLink はidを付けられる',
	'<a href="dict.php?keyBox=zere&amp;type=both&amp;mode=prt&amp;page=2&amp;id=42">',
	makeLink('zere', 'both', 'prt', 2, 42)
);

$_GET = array('Idf' => 'true', 'voicing' => 'true');
is_same(
	'makeLink はイジェール文字表示と連濁の指定を引き継ぐ',
	'<a href="dict.php?keyBox=zere&amp;type=both&amp;mode=prt&amp;page=1&amp;Idf=true&amp;voicing=true">',
	makeLink('zere', 'both', 'prt', 1)
);
$_GET = array();

//////////////////////////////////////////////////
//静的ファイルのURL
//////////////////////////////////////////////////

is_same(
	'assetUrl は更新時刻を付ける',
	'dict.css?v=' . filemtime(__DIR__ . '/../dict.css'),
	assetUrl('dict.css')
);
is_same(
	'assetUrl は外部のURLをそのまま返す',
	'https://www.gstatic.com/charts/loader.js',
	assetUrl('https://www.gstatic.com/charts/loader.js')
);
is_same('assetUrl は無いファイルをそのまま返す', 'none.js', assetUrl('none.js'));

//////////////////////////////////////////////////
//検索
//////////////////////////////////////////////////

$verb = makeEntry('zere', '動詞', array('食べる'), array(array('title' => '語源', 'text' => 'ze:re')), 10);
$noun = makeEntry('kazere', '名詞', array('食事(名)'), array(array('title' => '語法', 'text' => 'zereの派生')), 11);

//stripos が0を返す先頭一致でも取りこぼさないこと
is_same('見出し語検索は先頭一致でもヒットする', true, isHit($verb, 'zere', 'word', 'prt'));
is_same('見出し語検索は途中一致でもヒットする', true, isHit($noun, 'zere', 'word', 'prt'));
is_same('見出し語検索は訳語を対象にしない', false, isHit($verb, '食べる', 'word', 'prt'));
is_same('訳語検索は見出し語を対象にしない', false, isHit($verb, 'zere', 'trans', 'prt'));
is_same('訳語検索は訳語にヒットする', true, isHit($verb, '食べる', 'trans', 'prt'));
is_same('見出し語・訳語検索は両方にヒットする', true, isHit($verb, 'zere', 'both', 'prt'));
is_same('見出し語・訳語検索は解説を対象にしない', false, isHit($noun, '派生', 'both', 'prt'));
is_same('全文検索は解説にもヒットする', true, isHit($noun, '派生', 'all', 'prt'));
is_same('全文検索は品詞にもヒットする', true, isHit($noun, '名詞', 'all', 'prt'));
is_same('見出し語・訳語検索はカッコ以左を除いて訳語を照合する', false, isHit($noun, '食事(', 'both', 'prt'));
is_same('完全一致は部分一致でヒットしない', false, isHit($noun, 'zere', 'both', 'perf'));
is_same('完全一致は大文字小文字を無視して一致する', true, isHit($verb, 'ZERE', 'both', 'perf'));
is_same('前方一致は先頭のみ一致する', true, isHit($noun, 'kaze', 'both', 'fwd'));
is_same('前方一致は途中一致でヒットしない', false, isHit($noun, 'zere', 'both', 'fwd'));

//////////////////////////////////////////////////
//検索語の整形
//////////////////////////////////////////////////

is_same('全角スペースで区切れる', array('a', 'b'), parseKeywords('a　b', 'both', 'prt'));
is_same('連続スペースと前後の空白を詰める', array('a', 'b'), parseKeywords('  a   b  ', 'both', 'prt'));
is_same('ダブルコーテーションの囲いを優先する', array('a b'), parseKeywords('"a b"', 'both', 'prt'));
is_same('完全一致では区切らずひとつに戻す', array('a b'), parseKeywords('a b', 'both', 'perf'));
is_same('通常検索では記号を落とす', array('arin'), parseKeywords('-(a)rin', 'both', 'prt'));
is_same('全文検索では記号を残す', array('-(a)rin'), parseKeywords('-(a)rin', 'all', 'prt'));
is_same('空の検索語は空配列になる', array(), parseKeywords('', 'both', 'prt'));
is_same('未入力は空配列になる', array(), parseKeywords(null, 'both', 'prt'));
is_same('記号のみの検索語は空配列になる', array(), parseKeywords('-()', 'both', 'prt'));

//////////////////////////////////////////////////
//複数語検索
//////////////////////////////////////////////////

$words = array(
	'a' => makeEntry('zere', '動詞', array('食べる'), array(), 10),
	'b' => makeEntry('kazere', '名詞', array('食事'), array(), 11),
	'c' => makeEntry('mira', '名詞', array('水'), array(), 12),
);
is_same('複数語はAND条件になる', array('b'), searchEntries($words, array('ze', '食事'), 'both', 'prt', false));
is_same('一致しない組み合わせは0件になる', array(), searchEntries($words, array('ze', '水'), 'both', 'prt', false));
is_same('単一語の検索も動く', array('a', 'b'), searchEntries($words, array('zere'), 'both', 'prt', false));
is_same('検索語なしは0件になる', array(), searchEntries($words, array(), 'both', 'prt', false));

//連濁: sere -> zere
is_same('連濁を含めない場合はヒットしない', array(), searchEntries($words, array('sere'), 'both', 'perf', false));
is_same('連濁を含める場合はヒットする', array('a'), searchEntries($words, array('sere'), 'both', 'perf', true));

is_same('idから見出し語を引ける', 'c', findEntryKeyById($words, 12));
is_same('存在しないidはnullを返す', null, findEntryKeyById($words, 999));

//////////////////////////////////////////////////
//例文
//////////////////////////////////////////////////

$exampleJson = array(
	'words' => array(
		makeEntry('zere', '動詞', array('食べる'), array(), 10),
		makeEntry('mira', '名詞', array('水'), array(), 12),
	),
	'examples' => array(
		array(
			'id' => 5, 'sentence' => 'Ref mirau zere.', 'translation' => '私は水を飲む。',
			'tags' => array(), 'words' => array(array('id' => 12), array('id' => 10), array('id' => 999)),
			'offer' => array('catalog' => 'zpdicDaily', 'number' => 3),
		),
		array(
			'id' => 1, 'sentence' => 'Ref zere.', 'translation' => '私は食べる。', 'supplement' => '補足',
			'tags' => array('日常'), 'words' => array(array('id' => 10), array('id' => 10)),
			'offer' => array('catalog' => 'zpdicDaily', 'number' => 1),
		),
	),
);
$exampleIndex = makeExampleIndex($exampleJson);

is_same('例文をid順に並べ替える', array(1, 5), array_column($exampleIndex['examples'], 'id'));
is_same('欠けている任意項目を空で埋める', '', $exampleIndex['examples'][1]['supplement']);
is_same('単語IDから例文を引ける', array(0, 1), $exampleIndex['byWordId'][10]);
is_same('例文を持たない単語は索引に載らない', false, isset($exampleIndex['byWordId'][11]));
is_same('単語IDから見出し語を引ける', 'mira', $exampleIndex['formById'][12]);
is_same('検索用テキストに原文と訳文を含む', true, strpos($exampleIndex['textByWordId'][12], '水を飲む') !== false);
is_same('検索用テキストにタグを含む', true, strpos($exampleIndex['textByWordId'][10], '日常') !== false);
is_same('例文が無い辞書でも索引を作れる', array(), makeExampleIndex(array('words' => array()))['examples']);

//全文検索の対象に例文を含める
$exampleWords = $exampleJson['words'];
is_same('全文検索は例文の原文にヒットする',
	array(0, 1), searchEntries($exampleWords, array('mirau'), 'all', 'prt', false, $exampleIndex));
is_same('全文検索は例文の訳文にヒットする',
	array(0), searchEntries($exampleWords, array('食べる。'), 'all', 'prt', false, $exampleIndex));
is_same('見出し語・訳語検索は例文を対象にしない',
	array(), searchEntries($exampleWords, array('食べる。'), 'both', 'prt', false, $exampleIndex));
is_same('索引を渡さなければ例文は検索されない',
	array(), searchEntries($exampleWords, array('食べる。'), 'all', 'prt', false));

//例文の表示
ob_start();
renderEntry($exampleWords[1], 'both', 'prt', $exampleIndex);
$html = ob_get_clean();
is_same('単語欄に例文を出す', true, strpos($html, 'Ref mirau zere.') !== false);
is_same('単語欄では例文にid属性を振らない', false, strpos($html, 'id="example-5"'));
is_same('例文の使用単語をリンクにする', true, strpos($html, '&amp;id=10">zere</a>') !== false);
is_same('表示中の単語自身は使用単語に並べない', false, strpos($html, '&amp;id=12">mira</a>'));
is_same('辞書に無い単語IDは並べない', false, strpos($html, 'id=999'));

$relatedEntry = makeEntry('mira', '名詞', array('水'), array(array('title' => '語法', 'text' => '解説')), 12);
$relatedEntry['relations'] = array(array('title' => '参照', 'entry' => array('id' => 10, 'form' => 'zere')));
ob_start();
renderEntry($relatedEntry, 'both', 'prt', $exampleIndex);
$html = ob_get_clean();
is_same('例文は関連語より下に出す', true, strpos($html, 'wordRelation') < strpos($html, 'wordExamples'));

ob_start();
renderEntry(makeEntry('kere', '動詞', array('する'), array(), 11), 'both', 'prt', $exampleIndex);
$html = ob_get_clean();
is_same('例文が無ければ欄を出さない', false, strpos($html, 'wordExamples'));

//例文一覧ページ側の表示
ob_start();
renderExample($exampleIndex['examples'][1], $exampleIndex, 'both', 'prt');
$html = ob_get_clean();
is_same('例文一覧では例文にid属性を振る', true, strpos($html, 'id="example-5"') !== false);
is_same('例文一覧では全ての使用単語を並べる', true, strpos($html, '&amp;id=12">mira</a>') !== false);
is_same('出典を出す', true, strpos($html, 'zpdicDaily #3') !== false);

is_same('同じ単語を複数回使っても例文は1回だけ紐づく', 2, count($exampleIndex['byWordId'][10]));

//辞書データはエスケープして出力する
ob_start();
renderExample(array(
	'id' => 1, 'sentence' => '<script>', 'translation' => "一行目\n二行目", 'supplement' => '',
	'tags' => array('a&b'), 'words' => array(), 'offer' => array(),
), $exampleIndex, 'both', 'prt');
$html = ob_get_clean();
is_same('例文の原文をエスケープする', false, strpos($html, '<script>'));
is_same('例文の訳文の改行を<br />にする', true, strpos($html, '一行目<br />') !== false);
is_same('例文のタグをエスケープする', true, strpos($html, 'a&amp;b') !== false);
is_same('出典が無ければ出さない', false, strpos($html, 'exampleOffer'));

is_same('アンカー名は数字だけにする', 'example-1', exampleAnchor('1"><script>'));

//例文一覧のページ送り
ob_start();
renderExampleNavigation(45, 2);
$html = ob_get_clean();
is_same('例文数どおりにページ送りを出す', 3, substr_count($html, '<li'));
is_same('現在のページはリンクにしない', true, strpos($html, '<li class="currentPage" aria-current="page">2</li>') !== false);

ob_start();
renderExampleNavigation(20, 1);
$html = ob_get_clean();
is_same('1ページに収まる場合はページ送りを出さない', '<nav aria-label="ページ送り"><ul class="navigation"></ul></nav>', $html);

//////////////////////////////////////////////////
//連濁
//////////////////////////////////////////////////

is_same('単子音の連濁', 'gere', initialVoicing('kere'));
is_same('二重子音の連濁', 'gzere', initialVoicing('ksere'));
is_same('変音記号付きの連濁', 'z\'gere', initialVoicing('s\'here'));
is_same('連濁しない頭子音はそのまま', 'mira', initialVoicing('mira'));
is_same('母音で始まる語はそのまま', 'eref', initialVoicing('eref'));

//////////////////////////////////////////////////
//派生形
//////////////////////////////////////////////////

$affixTable = loadAffixTable(__DIR__ . '/../affixTable.csv');
is_same('接辞テーブルを読み込める', 43, count($affixTable));

function derivedForms($wordForm, $pos, array $affixTable){
	$forms = array();
	foreach (makeDerivations($wordForm, $pos, $affixTable) as $singleDerivation){
		$forms[] = $singleDerivation['form'];
	}
	return $forms;
}

//名詞 mira + -(e)f（主格）。母音で終わるのでカッコ内は落ちる
$derivations = derivedForms('mira', '名詞', $affixTable);
is_same('母音で終わる名詞にはカッコ内を落とした接尾辞が付く', true, in_array('miraf', $derivations, true));
is_same('母音で終わる名詞には対格が付く', true, in_array('mirau', $derivations, true));

//子音で終わる名詞 sampan にはカッコ内が残る
$derivations = derivedForms('sampan', '名詞', $affixTable);
is_same('子音で終わる名詞にはカッコ内を残した接尾辞が付く', true, in_array('sampanef', $derivations, true));
is_same('名詞は語形のまま動詞化する', true, in_array('sampane', $derivations, true));
is_same('品詞を変えない接頭辞は語形に付く', true, in_array('mozampan', $derivations, true));

//記述詞は -n を外した語幹と -in を外した語幹の両方が語幹の候補になる
$derivations = derivedForms('kasin', '記述詞', $affixTable);
is_same('記述詞は-nを外した語幹に接頭辞が付く', true, in_array('tegasi', $derivations, true));
is_same('記述詞は-inを外した語幹にも接頭辞が付く', true, in_array('tegas', $derivations, true));
is_same('記述詞は語幹から動詞を派生する', true, in_array('kasie', $derivations, true));
is_same('品詞を変えない接頭辞は記述詞の語尾を残す', true, in_array('amgasin', $derivations, true));

//NO_VOICING 指定の接辞は連濁させない
$derivations = derivedForms('kere', '動詞', $affixTable);
is_same('NO_VOICING指定の接頭辞は連濁させない', true, in_array('mirkere', $derivations, true));
is_same('動詞の接尾辞は語末のeを外した語幹に付く', true, in_array('keresk', $derivations, true));
is_same('接尾辞のカッコ内母音は語幹の末尾で決まる', true, in_array('kerin', $derivations, true));
is_same('接尾辞のカッコ内母音を見出し語の末尾で決めない', false, in_array('kern', $derivations, true));

//eで終わらない動詞、nで終わらない記述詞から余分な1文字を落とさない
$derivations = derivedForms('ennast', '動詞', $affixTable);
is_same('eで終わらない動詞は語形がそのまま語幹になる', true, in_array('ennastesk', $derivations, true));
$derivations = derivedForms('poko', '記述詞', $affixTable);
is_same('nで終わらない記述詞は語形がそのまま語幹になる', true, in_array('teboko', $derivations, true));

//複数の品詞を持つ見出し語は、全ての品詞の派生形を出す
$multiPos = makeEntry('kasin', '記述詞', array('赤い'));
$multiPos['translations'][] = array('title' => '名詞', 'forms' => array('赤'));
$multiPos['translations'][] = array('title' => '記述詞', 'forms' => array('赤く'));
is_same('同じ品詞が複数の訳語欄にあっても一度だけ扱う', array('記述詞', '名詞'), entryPosList($multiPos));
$derivations = array();
foreach (entryPosList($multiPos) as $singlePos){
	$derivations = array_merge($derivations, derivedForms('kasin', $singlePos, $affixTable));
}
is_same('1つ目の訳語欄の品詞で派生する', true, in_array('tegasi', $derivations, true));
is_same('2つ目以降の訳語欄の品詞も派生の対象にする', true, in_array('kasinef', $derivations, true));

//////////////////////////////////////////////////
//接辞サジェスト
//////////////////////////////////////////////////

function suggestionLabels(array $words, array $affixTable, array $keyWords, $maxDepth = DERIVATION_MAX_DEPTH){
	$labels = array();
	foreach (findDerivationSuggestions($words, $affixTable, $keyWords, $maxDepth) as $singleSuggestion){
		$labels[] = $singleSuggestion['form'] . '#' . $singleSuggestion['id'] . ' の ' . $singleSuggestion['description'];
	}
	return $labels;
}

$verbOnly = array(makeEntry('kere', '動詞', array('する'), array(), 1));

is_same('1段の派生形を辿る', array('kere#1 の 対格にあたる名詞派生'),
	suggestionLabels($verbOnly, $affixTable, array('keresk')));
is_same('接頭辞と接尾辞を同時に適用した形を辿る', array('kere#1 の 再帰自動詞形 の 対格にあたる名詞派生'),
	suggestionLabels($verbOnly, $affixTable, array('mirkeresk')));
is_same('3段重ねた形も辿る', array('kere#1 の 再帰自動詞形 の 対格にあたる名詞派生 の 主格'),
	suggestionLabels($verbOnly, $affixTable, array('mirkereskef')));
is_same('段数の上限を超える形は辿らない', array(),
	suggestionLabels($verbOnly, $affixTable, array('mirkereskef'), 2));
is_same('派生後の品詞が空の接辞からは更に派生させない', array(),
	suggestionLabels($verbOnly, $affixTable, array('mirkereskefu')));
is_same('同じ形になる別の接辞はそれぞれ出す',
	array('kere#1 の 命令形', 'kere#1 の 再帰自動詞形の主格にあたる名詞派生'),
	suggestionLabels($verbOnly, $affixTable, array('kera')));
is_same('検索語と関係のない語からは辿らない', array(),
	suggestionLabels($verbOnly, $affixTable, array('zzzzz')));

//語幹を共有する見出し語が複数ある場合、遠回りの解釈は出さない
$sharedStem = array(
	makeEntry('kere', '動詞', array('する'), array(), 1),
	makeEntry('ker', '名詞', array('こと'), array(), 2),
);
is_same('既にある見出し語を経由する解釈は出さない', array('kere#1 の 対格にあたる名詞派生'),
	suggestionLabels($sharedStem, $affixTable, array('keresk')));
is_same('検索語が複数あるときは全ての語について辿る',
	array('kere#1 の 対格にあたる名詞派生', 'ker#2 の 主格'),
	suggestionLabels($sharedStem, $affixTable, array('keresk', 'keref')));

//////////////////////////////////////////////////
//辞書順ソート
//仕様：https://zaslon.info/idyerin/辞書順について/
//////////////////////////////////////////////////

function hksSorted(array $forms){
	$entries = array();
	foreach ($forms as $index => $form){
		$entries[$index] = array('entry' => array('id' => $index, 'form' => $form));
	}
	uasort($entries, 'HKSCmpw');
	$sorted = array();
	foreach ($entries as $entry){
		$sorted[] = $entry['entry']['form'];
	}
	return $sorted;
}

//2語の前後関係を確かめる。ソートの安定性に頼らず、比較関数の返り値で直接判定する
function is_before($label, $former, $latter){
	$result = HKSCmpw(array('entry' => array('form' => $former)), array('entry' => array('form' => $latter)));
	if ($result < 0){
		global $passed;
		$passed++;
		return;
	}
	global $failed;
	$failed++;
	echo "FAIL: $label\n";
	echo "  「$former」が「$latter」より先になるはずが ", $result === 0 ? '同順（決着せず）' : '逆順', "\n";
}

//規則2 字母順
is_same('母音はeaoiuの順に並ぶ', array('e', 'a', 'o', 'i', 'u'), hksSorted(array('u', 'i', 'o', 'a', 'e')));
is_same('子音はhkstcnrmpfgzdbvの順に並ぶ',
	array('ha', 'ka', 'sa', 'ta', 'ca', 'na', 'ra', 'ma', 'pa', 'fa', 'ga', 'za', 'da', 'ba', 'va'),
	hksSorted(array('va', 'ba', 'da', 'za', 'ga', 'fa', 'pa', 'ma', 'ra', 'na', 'ca', 'ta', 'sa', 'ka', 'ha')));
is_same('数字と記号は字母の後に並ぶ', array('va', 'v0', 'v9', 'v/', 'v,'), hksSorted(array('v,', 'v/', 'v9', 'v0', 'va')));
is_same('空白は字母順の先頭', array('et a', 'ete'), hksSorted(array('ete', 'et a')));
is_before('空白を含む語は同じ綴りで始まる語より先', 'etig amziskaomin', 'etige');
is_same('前方が同じ場合は処理した文字列が短い方を先', array('ka', 'kata'), hksSorted(array('kata', 'ka')));

//規則1 「-」「(」「)」「'」は比較前に削除し、大文字小文字を区別しない
//「-」は規則2の比較対象から消えるため、3語とも処理した文字列は eta になり、規則5と規則6で決着する
is_same('ハイフンは語頭でも語中でも語末でも比較対象から外れる',
	array('eta', 'eta-', 'et-a'), hksSorted(array('et-a', 'eta-', 'eta')));
is_before('括弧は無視されるので et(e)- は eta より先', "et'(e)-", 'ETa');
is_before('アポストロフィは字母として数えない', "et'a", 'etas');

//規則3 「'」が無い方を先
is_before('処理した文字列が同一なら「\'」が無い方を先', '-(e)ta', "et'a");
is_before('処理した文字列が同一なら「\'」が無い方を先（記号つき同士）', 'eta-s', "et'as");

//規則4 元の文字列を先頭から比較して、大文字を有する方を先
is_before('先頭の大文字が先', 'ETa', 'EtA');
is_before('後ろの大文字も小文字より先', 'EtA', 'Eta');
is_before('大文字を持つ語は持たない語より先', 'eTa', 'eta');

//規則5 記号が含まれない方を先
is_before('記号が無い方を先', 'Eta', 'Eta-');
is_before('記号が無い方を先（小文字）', 'eta', 'eta-');
is_same('記号を含まない語が先に並ぶ', array('rin', '-rin'), hksSorted(array('-rin', 'rin')));

//規則6 「-」の位置が語末に近い方を先
is_before('語末の「-」が語中の「-」より先', 'et(a)-', 'et-a');
is_before('語中の「-」が語頭の「-」より先', 'et-a', '-eta');

//規則7 元の文字列が短い方を先
is_before('規則6まで同着なら元の文字列が短い方を先', 'eta-', 'et(a)-');
is_before('規則6まで同着なら元の文字列が短い方を先（語頭ハイフン）', '-eta', '-(e)ta');

//仕様書に掲載されている並び順の例を、そのまま再現できること
$specExample = array(
	"et'(e)-", 'ETa', 'EtA', 'Eta', 'Eta-', 'eTa', 'eta', 'eta-',
	'et(a)-', 'et-a', '-eta', '-(e)ta', "et'a", 'etas', 'eta-s', "et'as", 'etasa',
);
is_same('仕様書の例をソートで再現する', $specExample, hksSorted(array_reverse($specExample)));
//ソートの安定性に助けられていないことを、隣接する組すべてで確かめる
foreach ($specExample as $index => $singleForm){
	if (isset($specExample[$index + 1])){
		is_before('仕様書の例 ' . ($index + 1) . '番目と' . ($index + 2) . '番目', $singleForm, $specExample[$index + 1]);
	}
}

//////////////////////////////////////////////////
//表示
//////////////////////////////////////////////////

//辞書データもエスケープして出力する
ob_start();
renderEntry(makeEntry('<script>', '名詞', array('a&b')), 'both', 'prt');
$html = ob_get_clean();
is_same('見出し語をエスケープする', false, strpos($html, '<script>'));
is_same('訳語をエスケープする', true, strpos($html, 'a&amp;b') !== false);

ob_start();
renderEntry(makeEntry('mira', '名詞', array('水'), array(array('title' => '用例', 'text' => "一行目\n二行目"))), 'both', 'prt');
$html = ob_get_clean();
is_same('用例の改行を<br />にする', true, strpos($html, '一行目<br />') !== false);

ob_start();
renderEntry(makeEntry('mira', '名詞', array('水'), array(array('title' => '発音記号', 'text' => 'mira'))), 'both', 'prt');
$html = ob_get_clean();
is_same('表示対象外の項目は要素ごと出さない', false, strpos($html, 'wordContents'));

//発音記号
ob_start();
renderEntry(makeEntry('AVG', '名詞', array('水'), array(array('title' => '発音記号', 'text' => 'aːveg'))), 'both', 'prt');
$html = ob_get_clean();
is_same('辞書データの発音記号をそのまま出す', true, strpos($html, '<span class="wordPronunciation">/aːveg/</span>') !== false);
is_same('辞書データに発音記号があればJSに任せない', false, strpos($html, 'data-form'));

ob_start();
renderEntry(makeEntry('mira', '名詞', array('水'), array(array('title' => '発音記号', 'text' => ''))), 'both', 'prt');
$html = ob_get_clean();
is_same('発音記号が空欄なら見出し語を渡して空で置く', true, strpos($html, '<span class="wordPronunciation" data-form="mira"></span>') !== false);

ob_start();
renderEntry(makeEntry('mira', '名詞', array('水')), 'both', 'prt');
$html = ob_get_clean();
is_same('発音記号の項目自体が無くても見出し語を渡す', true, strpos($html, '<span class="wordPronunciation" data-form="mira"></span>') !== false);

ob_start();
renderEntry(makeEntry('a"><script>', '名詞', array('水')), 'both', 'prt');
$html = ob_get_clean();
is_same('JSに渡す見出し語をエスケープする', false, strpos($html, '<script>'));

ob_start();
renderPronunciationRules('"a" -> /X/; # </script><script>alert(1)</script>');
$html = ob_get_clean();
is_same('発音規則から<script>を閉じさせない', false, strpos($html, '</script><script>'));
is_same('発音規則をJSONとして埋め込む', '"a" -> /X/; # </script><script>alert(1)</script>',
	json_decode(substr($html, strlen('<script type="application/json" id="snojRules">'), -strlen('</script>'))));

ob_start();
renderPronunciationRules(null);
is_same('発音規則が無ければ要素ごと出さない', '', ob_get_clean());

//////////////////////////////////////////////////
//簡易なMarkdown変換（本体が無い環境用）
//////////////////////////////////////////////////

is_same('見出しを階層どおりに出す', '<h1>凡例</h1><h3>見出し語</h3>', markdownToHtml("# 凡例\n### 見出し語"));
is_same('#に続く空白が無ければ見出しにしない', '<p>#凡例</p>', markdownToHtml('#凡例'));
is_same('見出しの直後の空行なしでも地の文を分ける', '<h2>品詞</h2><p>各単語の品詞を示す。</p>',
	markdownToHtml("## 品詞\n各単語の品詞を示す。"));
is_same('地の文の改行を<br />にする', '<p>一行目<br />二行目</p>', markdownToHtml("一行目\n二行目"));
is_same('空行で段落を分ける', '<p>一段落目</p><p>二段落目</p>', markdownToHtml("一段落目\n\n二段落目"));
is_same('CRLFの辞書データでも段落を分ける', '<p>一段落目</p><p>二段落目</p>', markdownToHtml("一段落目\r\n\r\n二段落目"));
is_same('箇条書きをまとめる', '<ul><li>品詞</li><li>訳語</li></ul>', markdownToHtml("- 品詞\n- 訳語"));
is_same('番号付きの箇条書きを分ける', '<ul><li>あ</li></ul><ol><li>い</li></ol>', markdownToHtml("- あ\n1. い"));
is_same('区切り線を出す', '<hr />', markdownToHtml('---'));

is_same('表を組み立てる',
	'<table><thead><tr><th>略称</th><th>造語者</th></tr></thead><tbody><tr><td>cal</td><td>かりぐら</td></tr></tbody></table>',
	markdownToHtml("| 略称 | 造語者 |\n| --- | --- |\n| cal | かりぐら |"));
is_same('見出しの直後の表も読む', true,
	strpos(markdownToHtml("### 造語者\n| 略称 | 造語者 |\n| --- | --- |\n| cal | かりぐら |"), '<table>') !== false);
is_same('区切り行が無ければ表にしない', false, strpos(markdownToHtml("| a | b |\n| c | d |"), '<table>'));
//語源欄の説明のように、地の文に「|」が出るだけの行を表にしない
is_same('地の文の「|」を表にしない', false,
	strpos(markdownToHtml('語源欄は『造語者/言語略称:単語|意味』を一単位とする。'), '<table>'));
is_same('セルの数が足りない行も列に合わせる', true,
	strpos(markdownToHtml("| a | b |\n| --- | --- |\n| 1 |"), '<td>1</td><td></td>') !== false);
is_same('表の後の行を表に含めない', '<table><thead><tr><th>a</th></tr></thead><tbody></tbody></table><h2>次</h2>',
	markdownToHtml("| a |\n| --- |\n## 次"));

is_same('行内コードを出す', '<p>語尾の<code>-e</code>が付く</p>', markdownToHtml('語尾の`-e`が付く'));
is_same('行内コードの中では他の記法を読まない', '<p><code>**強調にしない**</code></p>', markdownToHtml('`**強調にしない**`'));
is_same('強調と取り消し線を出す', '<p><strong>太</strong><em>斜</em><del>消</del></p>', markdownToHtml('**太***斜*~~消~~'));
is_same('リンクを出す', '<p><a href="https://zaslon.info/">本体</a></p>', markdownToHtml('[本体](https://zaslon.info/)'));
is_same('危険なURLはリンクにしない', '<p>[押す](javascript:alert(1))</p>', markdownToHtml('[押す](javascript:alert(1))'));
is_same('コードブロックを出す', '<pre><code>a &lt; b</code></pre>', markdownToHtml("```\na < b\n```"));

is_same('辞書データをエスケープする', '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>', markdownToHtml('<script>alert(1)</script>'));
is_same('表の中もエスケープする', true, strpos(markdownToHtml("| <script> |\n| --- |\n| a |"), '&lt;script&gt;') !== false);

//////////////////////////////////////////////////
//凡例
//////////////////////////////////////////////////

//本体（zaslon-site）が隣にあるかどうかで結果が変わるため、無いことにするパスを渡して確かめる
const NO_RENDERER = '/no/such/common/markdown.php';

ob_start();
renderLegend("# 凡例\n本文\n\n| a | b |\n| --- | --- |\n| 1 | 2 |", NO_RENDERER);
$html = ob_get_clean();
is_same('本体が無ければ辞書側の変換で出す', true, strpos($html, '<div class="legend"><h1>凡例</h1>') === 0);
is_same('本体が無くても表をHTMLにする', true, strpos($html, '<table>') !== false);

ob_start();
renderLegend("<script>alert(1)</script>", NO_RENDERER);
is_same('辞書側の変換でも凡例をエスケープする', false, strpos(ob_get_clean(), '<script>'));

ob_start();
renderLegend(null);
is_same('凡例が無ければその旨を出す', '<p>凡例はまだ登録されていません。</p>', ob_get_clean());

//語源欄でイジェール文字にする範囲。<…> が対象。例は辞書ソフト（ZasDictWin の Tests/EtymologyTests.cs）と同じ
function show_etymology($text){
	return implode(' ', array_map(function ($segment){
		return $segment[1] ? '<' . $segment[0] . '>' : '[' . $segment[0] . ']';
	}, splitEtymology($text)));
}
foreach (array(
	'' => '',
	'dos+icen' => '<dos> [+] <icen>',
	'cal/mo+aker' => '[cal/] <mo> [+] <aker>',
	'*nes+for|足の重ねる所' => '[*] <nes> [+] <for> [|足の重ねる所]',
	'ru:Кобальт' => '[ru:] [Кобальт]',
	'a:>i.t:' => '[a:] [>] [i.t:]',
	'nudi>' => '<nudi> [>]',
	'i:sAna' => '[i:] <sAna>',
	'i.s:ab' => '[i.s:] <ab>',
	'i.r:ab' => '[i.r:] <ab>',
	'en:apple' => '[en:] [apple]',
	'ix:apple' => '[ix:] [apple]',
	'abcde:xyz' => '<abcde> [:] <xyz>',
	'かりぐら/mo' => '[かりぐら/] <mo>',
	'「ab」' => '[「] <ab> [」]',
) as $etymology => $expected){
	is_same('語源欄の書体の範囲: ' . $etymology, $expected, show_etymology($etymology));
}
foreach (array('cal/mo+aker>|原義>|変化後', 'ru:Кобальт+i:ab|意味', '++>>', "afaveからの<誤>'生成'") as $etymology){
	ob_start();
	renderEtymology($etymology);
	is_same('語源欄の文字が欠けない: ' . $etymology, $etymology, htmlspecialchars_decode(strip_tags(ob_get_clean()), ENT_QUOTES));
}

ob_start();
renderLegend("   \n\n  ");
is_same('凡例が空白だけでもその旨を出す', '<p>凡例はまだ登録されていません。</p>', ob_get_clean());

//本体を隣に置いた環境（公開時と同じ配置）でだけ、変換そのものを確かめる
$siteRenderer = __DIR__ . '/../../common/markdown.php';
if (is_file($siteRenderer) && is_file(__DIR__ . '/../../vendor/autoload.php')){
	ob_start();
	renderLegend("# 凡例\n本文の`-e`\n\n| 発音記号 | 説明 |\n| --- | --- |\n| y | IPAの [j]。 |");
	$html = ob_get_clean();
	is_same('本体があれば見出しをHTMLにする', true, strpos($html, '<h1>凡例</h1>') !== false);
	is_same('本体があれば表をHTMLにする', true, strpos($html, '<table>') !== false);
	is_same('本体があれば行内コードをHTMLにする', true, strpos($html, '<code>-e</code>') !== false);

	//語源欄の説明のように、地の文に「|」が出るだけの行を表にしない
	ob_start();
	renderLegend('語源欄は『造語者/言語略称:単語|意味』を一単位とする。');
	is_same('地の文の「|」を表にしない', false, strpos(ob_get_clean(), '<table'));
}

//ページ送り
ob_start();
renderNavigation(45, 2, array('a', 'b'), 'both', 'prt');
$html = ob_get_clean();
is_same('総ページ数どおりにページ送りを出す', 3, substr_count($html, '<li'));
is_same('現在のページはリンクにしない', true, strpos($html, '<li class="currentPage" aria-current="page">2</li>') !== false);
is_same('ページ送りは検索語を引き継ぐ', true, strpos($html, 'keyBox=a+b') !== false);

ob_start();
renderNavigation(20, 1, array('a'), 'both', 'prt');
$html = ob_get_clean();
is_same('1ページに収まる場合はページ送りを出さない', '<nav aria-label="ページ送り"><ul class="navigation"></ul></nav>', $html);

//////////////////////////////////////////////////
//ページ送りの省略表示
//////////////////////////////////////////////////

//番号が昇順で重複せず、省略記号が続けて出ないこと
function isWellFormedNavigation(array $pages){
	$previousPage = 0;
	$previousWasGap = false;
	foreach ($pages as $singlePage){
		if ($singlePage === null){
			if ($previousWasGap){
				return false;
			}
			$previousWasGap = true;
			continue;
		}
		if ($singlePage <= $previousPage){
			return false;
		}
		$previousPage = $singlePage;
		$previousWasGap = false;
	}
	return true;
}

$navigationCases = array(
	array('総ページ数が省略の手前なら全て並べる', 9, 5, range(1, 9)),
	array('1ページだけでも番号を返す', 1, 1, array(1)),
	array('省略の境目の総ページ数では先頭と末尾だけ残す', 10, 1, array(1, 2, 3, null, 8, 9, 10)),
	array('先頭と隣り合う所には省略記号を挟まず、1ページ抜ける所には挟む', 10, 5, array(1, 2, 3, 4, 5, 6, null, 8, 9, 10)),
	array('中央のページは前後1ページと先頭・末尾を出す', 20, 10, array(1, 2, 3, null, 9, 10, 11, null, 18, 19, 20)),
	array('先頭のページでは先頭と重なる', 20, 1, array(1, 2, 3, null, 18, 19, 20)),
	array('先頭の3ページ目では次のページが続く', 20, 3, array(1, 2, 3, 4, null, 18, 19, 20)),
	array('先頭の4ページ目では前のページが先頭と隣り合う', 20, 4, array(1, 2, 3, 4, 5, null, 18, 19, 20)),
	array('最後のページでは末尾と重なる', 20, 20, array(1, 2, 3, null, 18, 19, 20)),
	array('末尾の手前では次のページが末尾と隣り合う', 20, 17, array(1, 2, 3, null, 16, 17, 18, 19, 20)),
	array('末尾の3ページ目では前のページが続く', 20, 18, array(1, 2, 3, null, 17, 18, 19, 20)),
);
foreach ($navigationCases as $singleCase){
	list($label, $totalPages, $currentPage, $expected) = $singleCase;
	$pages = navigationPages($totalPages, $currentPage);
	is_same('navigationPages: ' . $label, $expected, $pages);
	is_same('navigationPages: ' . $label . '（昇順・重複なし・省略記号が続かない）', true, isWellFormedNavigation($pages));
}

ob_start();
renderNavigation(20 * 20, 10, array('a'), 'both', 'prt');
$html = ob_get_clean();
is_same('総ページ数が多ければ省略記号を2つ出す', 2, substr_count($html, '<li class="navigationGap">…</li>'));
is_same('省略したページ送りは番号と省略記号を合わせて11個', 11, substr_count($html, '<li'));
is_same('省略したページ送りでも現在のページはリンクにしない', true,
	strpos($html, '<li class="currentPage" aria-current="page">10</li>') !== false);
is_same('省略記号はリンクにしない', 0, preg_match('#<li class="navigationGap">[^<]*<a#u', $html));
is_same('省略したページ送りも検索語を引き継ぐ', true,
	strpos($html, '<li><a href="dict.php?keyBox=a&amp;type=both&amp;mode=prt&amp;page=20">20</a></li>') !== false);

ob_start();
renderNavigation(20 * 9, 1, array('a'), 'both', 'prt');
$html = ob_get_clean();
is_same('総ページ数が省略の手前なら省略記号を出さない', false, strpos($html, 'navigationGap'));
is_same('総ページ数が省略の手前なら全ページを並べる', 9, substr_count($html, '<li'));

//////////////////////////////////////////////////
//検索条件の読み取りと検索の実行
//////////////////////////////////////////////////

$savedGet = $_GET;

$_GET = array('keyBox' => 'zere', 'type' => 'all', 'mode' => 'perf', 'voicing' => 'true', 'id' => '12', 'page' => '3');
is_same('readSearchRequest はURLの検索条件を読む', array(
	'keyBox' => 'zere', 'type' => 'all', 'mode' => 'perf', 'includeVoicing' => true, 'id' => 12, 'page' => 3,
), readSearchRequest());

$_GET = array();
is_same('readSearchRequest は未指定なら既定値にする', array(
	'keyBox' => null, 'type' => 'both', 'mode' => 'prt', 'includeVoicing' => false, 'id' => null, 'page' => 1,
), readSearchRequest());

$_GET = array('keyBox' => '', 'type' => 'word; DROP', 'mode' => '../../x', 'id' => 'abc', 'page' => 'x');
$request = readSearchRequest();
is_same('readSearchRequest は空の検索語をnullにする', null, $request['keyBox']);
is_same('readSearchRequest は未知のtypeをbothにする', 'both', $request['type']);
is_same('readSearchRequest は未知のmodeをprtにする', 'prt', $request['mode']);
is_same('readSearchRequest は数字でないidをnullにする', null, $request['id']);
is_same('readSearchRequest は数字でないページを1にする', 1, $request['page']);

$_GET = array('id' => '-1', 'page' => '0');
$request = readSearchRequest();
is_same('readSearchRequest は負のidをnullにする', null, $request['id']);
is_same('readSearchRequest は0ページを1にする', 1, $request['page']);

$_GET = array('page' => '1');
is_same('readSearchRequest は1ページ目をそのまま読む', 1, readSearchRequest()['page']);
$_GET = array('page' => '999');
is_same('readSearchRequest は大きなページも寄せずに読む', 999, readSearchRequest()['page']);

$_GET = $savedGet;

function searchRequest(array $overrides){
	return array_merge(array(
		'keyBox' => null, 'type' => 'both', 'mode' => 'prt', 'includeVoicing' => false, 'id' => null, 'page' => 1,
	), $overrides);
}

//3ページになる件数の辞書
$manyWords = array();
for ($i = 1; $i <= 45; $i++){
	$manyWords['w' . $i] = makeEntry('mira', '名詞', array('水'), array(), 100 + $i);
}
$manyWords['other'] = makeEntry('zere', '動詞', array('食べる'), array(), 12);
$manyExampleIndex = makeExampleIndex(array('words' => $manyWords));

$result = runSearch($manyWords, $affixTable, $manyExampleIndex, searchRequest(array()));
is_same('runSearch は検索語が無ければ0件にする', 0, $result['hitAmount']);
is_same('runSearch は検索語が無ければ検索語を空にする', array(), $result['keyWords']);
is_same('runSearch は検索語が無ければ1ページ目にする', 1, $result['page']);

$result = runSearch($manyWords, $affixTable, $manyExampleIndex, searchRequest(array('keyBox' => 'mira')));
is_same('runSearch は一致した件数を返す', 45, $result['hitAmount']);
is_same('runSearch は一致した見出し語のキーを返す', 45, count($result['hitKeys']));
is_same('runSearch は1ページ目の先頭を0番目にする', 0, $result['firstIndex']);

$result = runSearch($manyWords, $affixTable, $manyExampleIndex, searchRequest(array('keyBox' => 'mira', 'page' => 2)));
is_same('runSearch は指定したページを返す', 2, $result['page']);
is_same('runSearch はページの先頭の位置を返す', WORDS_PER_PAGE, $result['firstIndex']);

$result = runSearch($manyWords, $affixTable, $manyExampleIndex, searchRequest(array('keyBox' => 'mira', 'page' => 999)));
is_same('runSearch は存在しないページを最終ページに寄せる', 3, $result['page']);
is_same('runSearch は寄せたページの先頭の位置を返す', WORDS_PER_PAGE * 2, $result['firstIndex']);

$result = runSearch($manyWords, $affixTable, $manyExampleIndex, searchRequest(array('keyBox' => 'zzzzz', 'page' => 5)));
is_same('runSearch は0件なら1ページ目にする', 1, $result['page']);

$result = runSearch($manyWords, $affixTable, $manyExampleIndex, searchRequest(array('keyBox' => 'mira', 'id' => 12)));
is_same('runSearch はid指定を検索条件より優先する', array('other'), $result['hitKeys']);
is_same('runSearch はid指定では派生の提案を出さない', array(), $result['suggestions']);

$result = runSearch($manyWords, $affixTable, $manyExampleIndex, searchRequest(array('keyBox' => 'mira', 'id' => 999)));
is_same('runSearch は存在しないidでは0件にする', 0, $result['hitAmount']);

$result = runSearch($manyWords, $affixTable, $manyExampleIndex, searchRequest(array('id' => 12)));
is_same('runSearch は検索語が無ければidを見ない', 0, $result['hitAmount']);

//////////////////////////////////////////////////
//検索結果の領域
//////////////////////////////////////////////////

function searchResultsHtml(array $words, array $exampleIndex, $snojRules, array $request){
	global $affixTable;
	ob_start();
	renderSearchResults($words, $exampleIndex, $snojRules, $request, runSearch($words, $affixTable, $exampleIndex, $request));
	return ob_get_clean();
}

is_same('検索語が無ければ案内文とページ送りの枠だけを出す',
	'<p>検索ワードを入力してください。</p><nav aria-label="ページ送り"><ul class="navigation"></ul></nav>',
	searchResultsHtml($manyWords, $manyExampleIndex, '"a" -> /a/;', searchRequest(array())));

$html = searchResultsHtml($manyWords, $manyExampleIndex, '"a" -> /a/;', searchRequest(array('keyBox' => 'zzzzz')));
is_same('0件の件数を出す', true, strpos($html, '<p class="result">zzzzz での検索結果：0件</p>') !== false);
is_same('0件なら発音規則を出さない', false, strpos($html, 'snojRules'));

$html = searchResultsHtml($manyWords, $manyExampleIndex, '"a" -> /a/;', searchRequest(array('keyBox' => 'mira', 'page' => 2)));
is_same('一致した件数と表示中の範囲を出す', true, strpos($html, '<p class="result">mira での検索結果：45件(21から40件目)</p>') !== false);
is_same('1ページ分の単語欄を出す', WORDS_PER_PAGE, substr_count($html, '<ul class="wordEntry">'));
is_same('一致すれば発音規則を出す', true, strpos($html, '<script type="application/json" id="snojRules">') !== false);
is_same('検索結果の領域にページ送りを出す', true, strpos($html, '<li class="currentPage" aria-current="page">2</li>') !== false);

$html = searchResultsHtml($manyWords, $manyExampleIndex, null, searchRequest(array('keyBox' => 'mira')));
is_same('辞書データに発音規則が無ければ出さない', false, strpos($html, 'snojRules'));

$html = searchResultsHtml($manyWords, $manyExampleIndex, null, searchRequest(array('keyBox' => '<script>alert(1)</script>')));
is_same('件数表示の検索語をエスケープする', false, strpos($html, '<script>'));
is_same('件数表示に検索語をエスケープして出す', true, strpos($html, '&lt;script&gt;alert(1)&lt;/script&gt; での検索結果') !== false);

//////////////////////////////////////////////////
//検索ページと結果の断片（dict.php / results.php）
//////////////////////////////////////////////////

//ページの変数を他のテストに漏らさないよう、関数の中で読み込む
function renderScript($script, array $query){
	$savedGet = $_GET;
	$_GET = $query;
	ob_start();
	include __DIR__ . '/../' . $script;
	$html = ob_get_clean();
	$_GET = $savedGet;
	return $html;
}

$pageCases = array(
	'検索語なし'             => array(),
	'複数ページになる検索語' => array('keyBox' => 'mir', 'type' => 'both', 'mode' => 'prt', 'page' => '1'),
	'同じ検索語の2ページ目'  => array('keyBox' => 'mir', 'type' => 'both', 'mode' => 'prt', 'page' => '2'),
	'id指定'                 => array('keyBox' => 'zere', 'type' => 'both', 'mode' => 'prt', 'page' => '1', 'id' => '10'),
	'省略記号が出る検索語'   => array('keyBox' => 'a', 'type' => 'both', 'mode' => 'prt', 'page' => '10', 'Idf' => 'true', 'voicing' => 'true'),
);
foreach ($pageCases as $label => $query){
	$fragment = renderScript('results.php', $query);
	$page = renderScript('dict.php', $query);
	is_same('results.php は dict.php の #results の中身と同じ（' . $label . '）', true,
		strpos($page, '<div id="results">' . $fragment . '</div>') !== false);
	is_same('results.php は断片だけを返す（' . $label . '）', false, strpos($fragment, '<html'));
}
//上の一致が、複数ページ・省略記号の場合を本当に含んでいるかを確かめる
is_same('実データで複数ページになる検索語を使っている', true,
	strpos(renderScript('results.php', $pageCases['同じ検索語の2ページ目']), '<li class="currentPage" aria-current="page">2</li>') !== false);
is_same('実データで省略記号が出る検索語を使っている', 2,
	substr_count(renderScript('results.php', $pageCases['省略記号が出る検索語']), '<li class="navigationGap">…</li>'));

$page = renderScript('dict.php', array('keyBox' => 'zere'));
is_same('検索ページはフォームにidを付ける', true, strpos($page, '<form id="searchForm" class="searchForm" action="" method="GET" role="search">') !== false);
is_same('検索ページは入力の補助を切り、Enterの表示を検索にする', true,
	strpos($page, 'autocomplete="off" enterkeyhint="search"') !== false);
is_same('検索ページは通信失敗の注意書きの場所を置く', true,
	strpos($page, '<p id="searchStatus" class="searchStatus" role="status" hidden></p>') !== false);
is_same('検索ページはインクリメンタルサーチを発音記号の後に読む', true,
	strpos($page, 'pronunciation.js') < strpos($page, 'livesearch.js'));

//検索エンジンには条件の無いページだけを載せる
$noIndexTag = '<meta name="robots" content="noindex" />';
is_same('検索条件の付いた検索ページは検索エンジンに載せない', true, strpos($page, $noIndexTag) !== false);
is_same('検索エンジンに載せないページには canonical を出さない', false, strpos($page, 'rel="canonical"'));
foreach (array('id指定' => $pageCases['id指定'], 'イジェール文字表示だけ' => array('Idf' => 'true')) as $label => $query){
	is_same('検索条件の付いた検索ページは検索エンジンに載せない（' . $label . '）', true,
		strpos(renderScript('dict.php', $query), $noIndexTag) !== false);
}
$page = renderScript('dict.php', array());
is_same('条件の無い検索ページは検索エンジンに載せる', false, strpos($page, 'noindex'));
is_same('条件の無い検索ページは canonical を出す', true, strpos($page, 'rel="canonical"') !== false);
is_same('例文一覧の2ページ目以降は検索エンジンに載せない', true,
	strpos(renderScript('example.php', array('page' => '2')), $noIndexTag) !== false);
is_same('例文一覧の1ページ目は検索エンジンに載せる', false, strpos(renderScript('example.php', array()), 'noindex'));

//////////////////////////////////////////////////
//ホーム画面への追加（PWA）
//////////////////////////////////////////////////

$savedScriptName = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : null;

$_SERVER['SCRIPT_NAME'] = '/dict/manifest.php';
is_same('appBasePath は辞書を置いた場所を返す', '/dict/', appBasePath());
$_SERVER['SCRIPT_NAME'] = '/manifest.php';
is_same('appBasePath はサイト直下でも二重のスラッシュにしない', '/', appBasePath());
$_SERVER['SCRIPT_NAME'] = '/webDictionary/sw.php';
is_same('appBasePath は辞書だけを別の場所に置いてもその場所を返す', '/webDictionary/', appBasePath());

$_SERVER['SCRIPT_NAME'] = '/dict/manifest.php';
$manifest = appManifest();
$config = dictConfig();
is_same('マニフェストは検索ページから始める', '/dict/dict.php', $manifest['start_url']);
is_same('マニフェストの受け持ちは辞書の置き場所', '/dict/', $manifest['scope']);
is_same('マニフェストのURLが変わってもアプリが別物にならないよう識別子を持つ', '/dict/dict.php', $manifest['id']);
is_same('マニフェストはアプリとして開く指定を持つ', 'standalone', $manifest['display']);

//起動時の画面はページを開く前に出てCSSのメディアクエリが効かないため、端末の設定を
//クライアントヒント（Chromium系）かマニフェストのURL（iOS向け・script.jsが付ける）で受け取る
$savedColorSchemeHint = isset($_SERVER['HTTP_SEC_CH_PREFERS_COLOR_SCHEME']) ? $_SERVER['HTTP_SEC_CH_PREFERS_COLOR_SCHEME'] : null;
$savedThemeParam = isset($_GET['theme']) ? $_GET['theme'] : null;
unset($_SERVER['HTTP_SEC_CH_PREFERS_COLOR_SCHEME'], $_GET['theme']);

is_same('端末の設定が分からなければ起動時の色は明るい方', $config['app_theme_color'], appManifest()['theme_color']);
is_same('起動時の背景も枠と同じ色にする', $config['app_theme_color'], appManifest()['background_color']);

$_GET['theme'] = 'dark';
is_same('マニフェストのURLで暗い方を求められたらその色を出す', $config['app_theme_color_dark'], appManifest()['theme_color']);
$_GET['theme'] = 'darkish; DROP';
is_same('知らない値は明るい方として扱う', $config['app_theme_color'], appManifest()['theme_color']);
unset($_GET['theme']);

$_SERVER['HTTP_SEC_CH_PREFERS_COLOR_SCHEME'] = 'dark';
is_same('端末がダークモードなら起動時の色も暗くする', $config['app_theme_color_dark'], appManifest()['theme_color']);
is_same('起動時の背景も暗くする', $config['app_theme_color_dark'], appManifest()['background_color']);
$_GET['theme'] = 'dark';
$_SERVER['HTTP_SEC_CH_PREFERS_COLOR_SCHEME'] = 'light';
is_same('読みに来た時点の端末の設定は、URLに付いた値より優先する', $config['app_theme_color'], appManifest()['theme_color']);
unset($_GET['theme']);

if ($savedColorSchemeHint === null){
	unset($_SERVER['HTTP_SEC_CH_PREFERS_COLOR_SCHEME']);
}else{
	$_SERVER['HTTP_SEC_CH_PREFERS_COLOR_SCHEME'] = $savedColorSchemeHint;
}
if ($savedThemeParam !== null){
	$_GET['theme'] = $savedThemeParam;
}

is_same('明るい方の色はdesign-system.cssの--sw-color-background（明るい方）', '#ffffff', themeColor('light'));
is_same('暗い方の色はdesign-system.cssの--sw-color-background（暗い方）', '#181818', themeColor('dark'));
is_same('ホーム画面の名前はconfig.phpのapp_nameから取る', $config['app_name'], $manifest['short_name']);
is_same('アプリの名前はサイト名と揃える', $config['site_title'], $manifest['name']);
is_same(
	'ショートカットは検索ページ以外のページを、今いる場所からのURLで出す',
	array('/dict/spec.php', '/dict/example.php', '/dict/legend.php', '/dict/chart.php'),
	array_map(function ($shortcut){ return $shortcut['url']; }, $manifest['shortcuts'])
);

//Androidでホーム画面に追加するには192px以上のアイコンが要る
$largestIcon = 0;
foreach ($manifest['icons'] as $singleIcon){
	$sides = explode('x', $singleIcon['sizes']);
	$largestIcon = max($largestIcon, (int)$sides[0]);
}
is_same('ホーム画面用に192px以上のアイコンを載せる', true, $largestIcon >= 192);

//maskableのアイコンが取れないと、ホーム画面のアイコンは四角の中に小さく収まる見せ方に戻る
$maskableIcons = array_values(array_filter($manifest['icons'], function ($singleIcon){
	return $singleIcon['purpose'] === 'maskable';
}));
is_same('丸背景に収める用（maskable）のアイコンも載せる', true, count($maskableIcons) > 0);
is_same(
	'ズームした版を作れない環境では元の画像をそのまま渡す',
	'/no-such-icon.png',
	maskableIconSrc('/dict/', 0, array('src' => '/no-such-icon.png', 'sizes' => '512x512', 'type' => 'image/png'))
);

is_same('マニフェストはJSONとして出せる', $manifest, json_decode(manifestJson(), true));
is_same('マニフェストは日本語をそのまま出す', true, strpos(manifestJson(), $config['app_name']) !== false);

$precacheUrls = appPrecacheUrls();
is_same('通信できないとき用のページを取っておく', true, in_array('/dict/offline.php', $precacheUrls, true));
is_same(
	'CSSはページが読むのと同じ版付きのURLで取っておく',
	true,
	in_array('/dict/' . assetUrl('dict.css'), $precacheUrls, true)
);
is_same('デザインシステムのCSSも取っておく', true, in_array('/dict/' . assetUrl('design-system.css'), $precacheUrls, true));
is_same('生成元の全部品入りのCSSは取っておかない', array(), preg_grep('#design-system\.full#', $precacheUrls));

$menu = buildPageMenu('example');
is_same('メニューは今のページも残し、そこにだけ印を付ける', array('例文一覧'),
	array_values(array_map(function ($item){ return $item['label']; }, array_filter($menu, function ($item){ return $item['current']; }))));
is_same('メニューはconfig.phpのpagesの後にmenu_afterを並べる', count($config['pages']) + count($config['menu_after']), count($menu));
$page = renderScript('example.php', array());
is_same('今のページのメニュー項目にaria-currentを付ける（水平メニューとドロワー）', 2,
	substr_count($page, 'href="/dict/example.php" aria-current="page"') + substr_count($page, 'href="/dict/example.php" data-current aria-current="page"'));
is_same('ページが読まないsw.jsは取っておかない', array(), preg_grep('#/sw\.js#', $precacheUrls));
is_same('端末に入っていることのある書体は取っておかない', array(), preg_grep('/DoulosSIL/', $precacheUrls));

$serviceWorker = serviceWorkerScript();
is_same(
	'Service Workerは版を持つ（更新すると古いキャッシュが捨てられる）',
	true,
	strpos($serviceWorker, 'const CACHE_VERSION = "' . appVersion() . '"') !== false
);
is_same('Service Workerは辞書の置き場所を受け持つ', true, strpos($serviceWorker, 'const SCOPE = "/dict/"') !== false);
is_same('Service Workerは取っておくファイルの一覧を持つ', true, strpos($serviceWorker, '"/dict/offline.php"') !== false);
is_same('Service Workerは通信を横取りする', true, strpos($serviceWorker, "addEventListener('fetch'") !== false);
is_same('Service Workerは検索結果の断片に手を出さない', true, strpos($serviceWorker, "SCOPE + 'results.php'") !== false);
is_same('Service Workerはページ遷移以外で読まれたページをキャッシュ優先にしない', true,
	strpos($serviceWorker, '!STATIC_PATTERN.test(url.pathname)') !== false);
is_same('インクリメンタルサーチのスクリプトも取っておく', true, in_array('/dict/' . assetUrl('livesearch.js'), $precacheUrls, true));

if ($savedScriptName === null){
	unset($_SERVER['SCRIPT_NAME']);
}else{
	$_SERVER['SCRIPT_NAME'] = $savedScriptName;
}

//////////////////////////////////////////////////

ob_end_flush();
echo "\n", $failed === 0 ? "OK" : "NG", ": {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
