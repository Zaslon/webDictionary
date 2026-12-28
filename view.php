<?php
//検索結果の表示
require_once __DIR__ . '/func.php';
require_once __DIR__ . '/markdown.php';//凡例用。本体（zaslon-site）が無い環境での変換に使う

//検索結果の領域。dict.php の #results の中身と、results.php の応答本体を同じ物にするため1か所で出す
//$snojRules は辞書データの snoj（無ければ null）。$request は readSearchRequest()、$result は runSearch() の返り値
function renderSearchResults(array $words, array $exampleIndex, $snojRules, array $request, array $result){
	$type = $request['type'];
	$mode = $request['mode'];
	if (!$result['keyWords']){
		echo '<p>検索ワードを入力してください。</p>';
	}else{
		renderSuggestions($result['suggestions'], $type, $mode);

		$hitAmount = $result['hitAmount'];
		$firstIndex = $result['firstIndex'];
		echo '<p class="result">';
		if ($hitAmount === 0){
			echo_h($request['keyBox'] . ' での検索結果：0件');
		}else{
			echo_h($request['keyBox'] . ' での検索結果：' . $hitAmount . '件(' . ($firstIndex + 1) . 'から' . min($firstIndex + WORDS_PER_PAGE, $hitAmount) . '件目)');
		}
		echo '</p>';

		foreach (array_slice($result['hitKeys'], $firstIndex, WORDS_PER_PAGE) as $entryKey){
			renderEntry($words[$entryKey], $type, $mode, $exampleIndex);
		}
		if ($result['hitKeys']){
			renderPronunciationRules($snojRules);
		}
	}

	renderNavigation($result['hitAmount'], $result['page'], $result['keyWords'], $type, $mode);
}

function renderSuggestions(array $suggestions, $type, $mode){
	foreach ($suggestions as $singleSuggestion){
		echo '<p class="suggest">もしかして、';
		echo makeLink($singleSuggestion['form'], $type, $mode, 1, $singleSuggestion['id']);
		echo h($singleSuggestion['form']), '</a>';
		echo '<span class="wordId">#', h($singleSuggestion['id']), '</span>';
		echo 'の ', h($singleSuggestion['description']), ' ? </p>';
	}
}

//$exampleIndex は makeExampleIndex() の返り値。渡すとその単語を使う例文も並べる
function renderEntry(array $entry, $type, $mode, array $exampleIndex = array()){
	echo '<ul class="wordEntry">';
	renderWordForm($entry);
	renderTranslations($entry);
	renderContents($entry);
	renderRelations($entry, $type, $mode);
	renderExamples($entry, $exampleIndex, $type, $mode);
	echo '</ul>';
}

function renderWordForm(array $entry){
	$form = $entry["entry"]["form"];
	echo '<li class="wordForm"><span title="', h($form), '">', h($form), '</span>';
	renderPronunciation($entry);
	echo '</li>';
}

//辞書データに発音記号を持つのは綴りから導けない頭字語だけなので、
//それ以外は見出し語を渡して空欄で置き、pronunciation.jsがsnoj規則から埋める
function renderPronunciation(array $entry){
	foreach ($entry["contents"] as $singleContent){
		if ($singleContent["title"] !== PRONUNCIATION_TITLE){
			continue;
		}
		$pronunciation = trim($singleContent["text"]);
		if ($pronunciation !== ''){
			echo '<span class="wordPronunciation">/', h($pronunciation), '/</span>';
			return;
		}
	}
	echo '<span class="wordPronunciation" data-form="', h($entry["entry"]["form"]), '"></span>';
}

//pronunciation.jsに渡す発音規則。辞書データのsnojをそのまま埋め込む
//規則の中身に</script>があってもscript要素を閉じさせないよう、JSON_HEX_TAGで「<」を逃がす
function renderPronunciationRules($rules){
	if (!is_string($rules) || trim($rules) === ''){
		return;
	}
	echo '<script type="application/json" id="snojRules">';
	echo json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
	echo '</script>';
}

//同じ品詞が続く間はひとつのリストにまとめる
function renderTranslations(array $entry){
	if (!$entry["translations"]){
		return;
	}
	echo '<li>';
	$previousTitle = null;
	foreach ($entry["translations"] as $singleTranslation){
		if ($singleTranslation["title"] !== $previousTitle){
			if ($previousTitle !== null){
				echo '</ol>';
			}
			echo '<span class="wordTitle">', h($singleTranslation["title"]), '</span>';
			echo '<ol>';
			$previousTitle = $singleTranslation["title"];
		}
		echo '<li>', h(implode('、', $singleTranslation["forms"])), '</li>';
	}
	echo '</ol>';
	echo '</li>';
}

function renderContents(array $entry){
	foreach ($entry["contents"] as $singleContent){
		$title = $singleContent["title"];
		if ($title === "語源"){
			echo '<li class="wordContents">';
			echo '<span class="wordContentTitle">', h($title), '</span><br />';
			renderEtymology($singleContent["text"]);
			echo '</li>';
		}elseif ($title === "文化" || $title === "語法" || $title === "用例"){
			echo '<li class="wordContents">';
			echo '<span class="wordContentTitle">', h($title), '</span><br />';
			echo nl2br(h($singleContent["text"]));//辞書データ側で整形された改行に意味があるため保つ
			echo '</li>';
		}
		//発音記号など、上記以外の項目は表示対象外
	}
}

//語源欄。デリミタで区切り、単語とみなせる部分だけを検索リンクにする
//リンクの範囲とイジェール文字にする範囲は一致しない（廃用語はリンクにならないがイジェール語、外来語はその逆）ため、
//書体は splitEtymology() で別に決め、リンクの中でも切り替える
function renderEtymology($text){
	$segments = splitEtymology($text);
	$parts = preg_split('/([:\/*>+|])/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
	$partsAmount = count($parts);
	$isNextLink = true;
	foreach ($parts as $index => $singlePart){
		$isLink = $isNextLink;
		$isNextLink = true;

		//「.」を文字列に含むとき
		if (stripos($singlePart, '.') !== false){
			$isLink = false;
		//文字列が日本語を含むとき
		}elseif (isDoublebyte($singlePart)){
			$isLink = false;
		//文字列がデリミタで、次に影響を及ぼさないもののとき
		}elseif (preg_match('/[:\/>+]/u', $singlePart) === 1){
			$isLink = false;
		//文字列がデリミタで、次に影響を及ぼすもののとき
		}elseif (preg_match('/[*|]/u', $singlePart) === 1){
			$isLink = false;
			$isNextLink = false;
		//右端以外のとき、ひとつ右を見る
		}elseif ($index + 1 < $partsAmount){
			if (preg_match('/[:\/]/u', $parts[$index + 1]) === 1){
				$isLink = false;
			}
		}

		if ($isLink){
			echo makeLink($singlePart, 'both', 'fwd', 1);
		}
		renderEtymologyPart(strlen($singlePart), $segments);
		if ($isLink){
			echo '</a>';
		}
	}
}

//$segments の先頭から $length バイト分を取り出して出す。区間が長ければ残りを $segments に戻す
function renderEtymologyPart($length, array &$segments){
	while ($length > 0 && $segments){
		list($segmentText, $isIdyer) = array_shift($segments);
		$piece = substr($segmentText, 0, $length);
		if (strlen($segmentText) > $length){
			array_unshift($segments, array(substr($segmentText, $length), $isIdyer));
		}
		$length -= strlen($piece);
		echo $isIdyer ? '<span class="etymologyWord">' . h($piece) . '</span>' : h($piece);
	}
}

//語源欄を array(文字列, イジェール文字にするか) の並びに分ける。つなげると元の文字列に戻る
//辞書ソフト（ZasDictWin の Services/Etymology.cs）と同じ規則。変えるときは両方をそろえること
//辞書データの凡例にある {造語者/言語略称:単語|意味} の書式に沿い、+（合成）と >（変化）で区切った区間ごとに、
//言語略称が無いかイジェール語系のときの「単語」だけを対象にする
function splitEtymology($text){
	$segments = array();
	foreach (preg_split('/([+>])/', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $section){
		if ($section === '+' || $section === '>'){
			$segments[] = array($section, false);
			continue;
		}
		//造語者/
		if (preg_match('/^[A-Za-z]+\//', $section, $match) === 1){
			$segments[] = array($match[0], false);
			$section = substr($section, strlen($match[0]));
		}
		//言語略称:（英字と . だけの4字以内。長いものは略称ではなく単語とみなす）
		$isIdyer = true;
		if (preg_match('/^([A-Za-z][A-Za-z.]{0,3}):/', $section, $match) === 1){
			$isIdyer = isIdyerLanguage($match[1]);
			$segments[] = array($match[0], false);
			$section = substr($section, strlen($match[0]));
		}
		//|意味
		$barPosition = strpos($section, '|');
		$word = ($barPosition === false) ? $section : substr($section, 0, $barPosition);
		$meaning = substr($section, strlen($word));
		if ($isIdyer){
			//和訳や引用符が紛れていることがあるため、綴りに使う文字の連なりだけに絞る
			foreach (preg_split("/([A-Za-z'\\-]+)/", $word, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) as $run){
				$segments[] = array($run, preg_match("/^[A-Za-z'\\-]/", $run) === 1);
			}
		}elseif ($word !== ''){
			$segments[] = array($word, false);
		}
		if ($meaning !== ''){
			$segments[] = array($meaning, false);
		}
	}
	return $segments;
}

//語源欄の言語略称のうち、イジェール語を指すもの。
//i.a（宗教語）やi.s（セコーレ方言）のような方言・位相の略称も同じ文字を使う
function isIdyerLanguage($language){
	return preg_match('/^i(\.|$)/i', $language) === 1;
}

//例文を持たない語では欄ごと出さない
function renderExamples(array $entry, array $exampleIndex, $type, $mode){
	$wordId = $entry["entry"]["id"];
	if (!isset($exampleIndex['byWordId'][$wordId])){
		return;
	}
	echo '<li class="wordExamples">';
	echo '<span class="wordContentTitle">例文</span><br />';
	foreach ($exampleIndex['byWordId'][$wordId] as $exampleKey){
		renderExample($exampleIndex['examples'][$exampleKey], $exampleIndex, $type, $mode, $wordId);
	}
	echo '</li>';
}

//単語欄と例文一覧ページの両方から使う
//$currentWordId は表示中の見出し語のID。例文一覧ページのようにどの単語の欄でもない場合はnull
//ひとつの例文は複数の単語の欄に出るため、id属性は重複しない例文一覧ページ側にだけ振る
function renderExample(array $example, array $exampleIndex, $type, $mode, $currentWordId = null){
	$anchor = ($currentWordId === null) ? ' id="' . h(exampleAnchor($example['id'])) . '"' : '';
	echo '<div class="example"', $anchor, '>';

	echo '<div class="exampleSentence">';
	echo '<span class="exampleText">', h($example['sentence']), '</span>';//exampleTextはdict.jsがイジェール文字に切り替える対象
	echo '<span class="wordId">', makeExampleLink($example['id']), '#', h($example['id']), '</a></span>';
	echo '</div>';

	if ($example['translation'] !== ''){
		echo '<div class="exampleTranslation">', nl2br(h($example['translation'])), '</div>';//辞書データ側の改行に意味があるため保つ
	}
	if ($example['supplement'] !== ''){
		echo '<div class="exampleSupplement">', nl2br(h($example['supplement'])), '</div>';
	}
	if ($example['tags']){
		echo '<div class="exampleTags">';
		foreach ($example['tags'] as $singleTag){
			echo '<span class="exampleTag">', h($singleTag), '</span>';
		}
		echo '</div>';
	}

	renderExampleWords($example, $exampleIndex, $type, $mode, $currentWordId);
	renderExampleOffer($example);
	echo '</div>';
}

//辞書に無いIDと、表示中の単語自身は並べない
function renderExampleWords(array $example, array $exampleIndex, $type, $mode, $currentWordId = null){
	$formById = isset($exampleIndex['formById']) ? $exampleIndex['formById'] : array();
	$links = array();
	$shownIds = array();
	foreach ($example['words'] as $singleWord){
		if (!isset($singleWord['id'])){
			continue;
		}
		$wordId = $singleWord['id'];
		if ($wordId === $currentWordId || isset($shownIds[$wordId]) || !isset($formById[$wordId])){
			continue;
		}
		$shownIds[$wordId] = true;
		$links[] = makeLink($formById[$wordId], $type, $mode, 1, $wordId) . h($formById[$wordId]) . '</a>';
	}
	if (!$links){
		return;
	}
	echo '<div class="exampleWords"><span class="exampleLabel">使用単語</span>', implode('、', $links), '</div>';
}

function renderExampleOffer(array $example){
	if (!isset($example['offer']['catalog'], $example['offer']['number'])){
		return;
	}
	echo '<div class="exampleOffer">';
	echo h($example['offer']['catalog']), ' #', h($example['offer']['number']);
	echo '</div>';
}

function renderExampleNavigation($exampleAmount, $page){
	echo '<nav aria-label="ページ送り"><ul class="navigation">';
	if ($exampleAmount > EXAMPLES_PER_PAGE){
		$totalPages = (int)ceil($exampleAmount / EXAMPLES_PER_PAGE);
		for ($i = 1; $i <= $totalPages; $i++){
			if ($page === $i){
				echo '<li class="currentPage" aria-current="page">', h($i), '</li>';
			}else{
				echo '<li><a href="example.php?', h(http_build_query(array('page' => $i))), '">', h($i), '</a></li>';
			}
		}
	}
	echo '</ul></nav>';
}

//同じ見出しの関連語はまとめて読点で並べる
function renderRelations(array $entry, $type, $mode){
	$shownTitles = array();
	$isOpen = false;
	$isFirstOfTitle = true;
	foreach ($entry["relations"] as $singleRelation){
		if (!in_array($singleRelation["title"], $shownTitles, true)){
			if ($isOpen){
				echo '</li>';
			}
			echo '<li class="wordRelation"><span class="wordRelation">', h($singleRelation["title"]), '</span>';
			$shownTitles[] = $singleRelation["title"];
			$isOpen = true;
			$isFirstOfTitle = true;
		}
		if (!$isFirstOfTitle){
			echo ', ';
		}
		$isFirstOfTitle = false;
		echo makeLink($singleRelation["entry"]["form"], $type, $mode, 1, $singleRelation["entry"]["id"]);
		echo h($singleRelation["entry"]["form"]), '</a>';
	}
	if ($isOpen){
		echo '</li>';
	}
}

//本体（zaslon-site）のmarkdown.phpは、保存させたいリンクの判定で本体のsite_config()を呼ぶ。
//辞書側はcommon/lib.phpを読み込めない（後述）ため、同じ役割の辞書側の設定を返す代わりを置く
if (!function_exists('site_config')){
	function site_config(){
		return dictConfig();
	}
}

//辞書データのlegendのMarkdownをHTMLにする。
//記法の再実装を避け、文法書側の記事と同じ見た目にするため、本体（zaslon-site）があればそちらに任せる。
//辞書はFTPで別に置けるようにしてあるので、本体が無ければ辞書側の簡易な変換（markdown.php）に落とす
//（本体もサイトマップで辞書のconfig.phpをis_fileで確かめてから読む。index.phpのsitemap_dict_urls()）。
//本体側の呼び出し口はcommon/lib.phpのmarkdown_to_html()だが、lib.phpは辞書側と同じh()を定義するため
//読み込めない。名前空間付きの関数を直接呼ぶこと。
//$rendererPath : 本体のmarkdown.phpの場所。テストから差し替えるためだけの引数
function legendMarkdownToHtml($markdown, $rendererPath = null){
	if (!is_string($markdown)){
		return '';
	}
	if ($rendererPath === null){
		$rendererPath = __DIR__ . '/../common/markdown.php';//辞書はサイト直下の/dict/に置く
	}
	$autoloadPath = dirname($rendererPath) . '/../vendor/autoload.php';//markdown.phpが自分で読むが、無ければ致命的エラーになる
	if (is_file($rendererPath) && is_file($autoloadPath)){
		try{
			require_once $rendererPath;
			return \Zaslon\Markdown\to_html($markdown);
		}catch (Throwable $error){
			//変換に失敗しても凡例のページは出せるよう、辞書側の変換に落とす
		}
	}
	return markdownToHtml($markdown);
}

//凡例。辞書データのlegendはMarkdownなので、HTMLに変換して出す
function renderLegend($legend, $rendererPath = null){
	if (!is_string($legend) || trim($legend) === ''){
		echo '<p>凡例はまだ登録されていません。</p>';
		return;
	}
	echo '<div class="legend">', legendMarkdownToHtml($legend, $rendererPath), '</div>';
}

//短い検索語では数十ページになり、番号を全部並べると結果の前に何行も折り返すため、
//この総ページ数から間を省略記号にする
const PAGE_NAVIGATION_COLLAPSE_FROM = 10;
const PAGE_NAVIGATION_EDGE = 3;  //先頭・末尾に必ず出すページ数
const PAGE_NAVIGATION_AROUND = 1;//今のページの前後に出すページ数

//総ページ数が PAGE_NAVIGATION_COLLAPSE_FROM 以上のとき省略記号つきの番号列にする
//1ページだけ抜ける所（3, …, 5）も、並びの規則を揃えるため省略記号にする
//$currentPage は 1〜$totalPages に収まっている前提（runSearch() が寄せる）
//返り値：ページ番号(int)と省略記号(null)を並べた配列。例 array(1, 2, 3, null, 9, 10, 11, null, 18, 19, 20)
function navigationPages($totalPages, $currentPage){
	if ($totalPages < PAGE_NAVIGATION_COLLAPSE_FROM){
		return ($totalPages < 1) ? array() : range(1, $totalPages);
	}

	$shown = array_merge(
		range(1, PAGE_NAVIGATION_EDGE),
		range($currentPage - PAGE_NAVIGATION_AROUND, $currentPage + PAGE_NAVIGATION_AROUND),
		range($totalPages - PAGE_NAVIGATION_EDGE + 1, $totalPages)
	);
	$shown = array_filter(array_unique($shown), function ($singlePage) use ($totalPages){
		return $singlePage >= 1 && $singlePage <= $totalPages;
	});
	sort($shown);

	$pages = array();
	$previousPage = null;
	foreach ($shown as $singlePage){
		if ($previousPage !== null && $singlePage - $previousPage >= 2){
			$pages[] = null;
		}
		$pages[] = $singlePage;
		$previousPage = $singlePage;
	}
	return $pages;
}

function renderNavigation($hitAmount, $page, array $keyWords, $type, $mode){
	echo '<nav aria-label="ページ送り"><ul class="navigation">';
	if ($hitAmount > WORDS_PER_PAGE){
		$totalPages = (int)ceil($hitAmount / WORDS_PER_PAGE);
		$keyWord = implode(' ', $keyWords);
		foreach (navigationPages($totalPages, $page) as $singlePage){
			if ($singlePage === null){
				echo '<li class="navigationGap">…</li>';
			}elseif ($page === $singlePage){
				echo '<li class="currentPage" aria-current="page">', h($singlePage), '</li>';
			}else{
				echo '<li>', makeLink($keyWord, $type, $mode, $singlePage), h($singlePage), '</a></li>';
			}
		}
	}
	echo '</ul></nav>';
}
