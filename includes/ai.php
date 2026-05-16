<?php
declare(strict_types=1);

/**
 * AI応答エンジン。
 *  - サーバー設定に api_key があれば、その鍵で LLM(OpenAI/Anthropic) を呼ぶ。
 *    鍵はサーバー側 config.php にのみ保持し、ブラウザには一切渡さない。
 *  - api_key が空なら「デモモード」：サーバー側の簡易ロジックで応答を生成（必ず動く）。
 */

const ACTION_LABELS = [
    'mail'    => 'メール作成',
    'summary' => '議事録の要約',
    'polish'  => '文章の校正',
    'copy'    => 'キャッチコピー',
    'bullets' => '箇条書き整形',
];

/** 現在の動作モード（'openai' / 'anthropic' / 'demo'） */
function ai_mode(): string
{
    $ai = app_config()['ai'] ?? [];
    if (!empty($ai['api_key'])) return $ai['provider'] === 'anthropic' ? 'anthropic' : 'openai';
    return 'demo';
}

/**
 * @param array  $history 過去メッセージ [['role'=>'user'|'assistant','body'=>...], ...]
 * @param string $text    今回のユーザー入力
 * @param string $action  クイックアクション種別（mail/summary/...）または ''（通常）
 * @return array ['text'=>応答, 'source'=>表示用ラベル]
 */
function ai_reply(array $history, string $text, string $action): array
{
    if (ai_mode() !== 'demo') {
        try {
            return ai_call_llm($history, $text, $action);
        } catch (Throwable $ex) {
            // 失敗時はデモ応答にフォールバック
            return ['text' => ai_demo($text, $action), 'source' => 'デモ応答（API呼び出しに失敗：' . $ex->getMessage() . '）'];
        }
    }
    return ['text' => ai_demo($text, $action), 'source' => 'デモ応答（サーバー側の簡易ロジック）'];
}

/* ===================== 実LLM呼び出し（サーバー側） ===================== */
function ai_call_llm(array $history, string $text, string $action): array
{
    $ai = app_config()['ai'];
    $system = action_system_prompt($action);

    // 直近の文脈（最大10件）＋今回の入力
    $ctx = array_slice($history, -10);
    $ctx[] = ['role' => 'user', 'body' => ($action ? action_system_prompt($action) . "\n\n" : '') . $text];

    if (($ai['provider'] ?? 'openai') === 'anthropic') {
        $model = $ai['model'] ?: 'claude-3-5-haiku-20241022';
        $msgs = array_map(fn($m) => ['role' => $m['role'], 'content' => $m['body']], $ctx);
        $res = http_post_json('https://api.anthropic.com/v1/messages', [
            'x-api-key: ' . $ai['api_key'],
            'anthropic-version: 2023-06-01',
        ], ['model' => $model, 'max_tokens' => 1024, 'system' => $system, 'messages' => $msgs]);
        $out = $res['content'][0]['text'] ?? '';
        return ['text' => trim($out), 'source' => 'Anthropic（' . $model . '）'];
    }

    $model = $ai['model'] ?: 'gpt-4o-mini';
    $msgs = array_merge(
        [['role' => 'system', 'content' => $system]],
        array_map(fn($m) => ['role' => $m['role'], 'content' => $m['body']], $ctx)
    );
    $res = http_post_json('https://api.openai.com/v1/chat/completions', [
        'Authorization: Bearer ' . $ai['api_key'],
    ], ['model' => $model, 'messages' => $msgs]);
    $out = $res['choices'][0]['message']['content'] ?? '';
    return ['text' => trim($out), 'source' => 'OpenAI（' . $model . '）'];
}

function http_post_json(string $url, array $headers, array $body): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
    ]);
    $resp = curl_exec($ch);
    if ($resp === false) { $err = curl_error($ch); curl_close($ch); throw new RuntimeException($err ?: 'network'); }
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code < 200 || $code >= 300) throw new RuntimeException('HTTP ' . $code);
    $data = json_decode($resp, true);
    if (!is_array($data)) throw new RuntimeException('invalid response');
    return $data;
}

function action_system_prompt(string $action): string
{
    return [
        'mail'    => '次の用件をもとに、丁寧なビジネスメールを作成してください。',
        'summary' => '次の文章の要点を箇条書きで要約してください。',
        'polish'  => '次の文章をビジネス向けの丁寧な表現に校正してください。',
        'copy'    => '次のキーワードから、魅力的なキャッチコピーを5案作成してください。',
        'bullets' => '次の内容を見やすい箇条書きに整理してください。',
    ][$action] ?? 'あなたは日本語で答える有能な業務アシスタントです。';
}

/* ===================== デモモード（サーバー側ロジック） ===================== */
function ai_demo(string $text, string $action): string
{
    switch ($action) {
        case 'mail':    return demo_mail($text);
        case 'summary': return demo_summary($text);
        case 'polish':  return demo_polish($text);
        case 'copy':    return demo_copy($text);
        case 'bullets': return demo_bullets($text);
    }
    if (preg_match('/(要約|まとめ)/u', $text)) return demo_summary($text);
    if (preg_match('/(メール|文面)/u', $text)) return demo_mail($text);
    return "承知しました。次のような形でお手伝いできます。\n・ビジネスメールの作成\n・議事録の要約\n・文章の丁寧な校正\n・キャッチコピーの案出し\n・箇条書きの整形\n\n上のボタンを選ぶか、ご用件をもう少し詳しく教えてください。";
}

function demo_sentences(string $t): array
{
    $parts = preg_split('/[。\n！？.!?]/u', $t);
    return array_values(array_filter(array_map('trim', $parts), fn($s) => mb_strlen($s) > 1));
}
function demo_mail(string $t): string
{
    $subj = mb_strlen($t) > 22 ? mb_substr($t, 0, 22) . '…' : ($t ?: 'ご連絡');
    return "件名：{$subj}\n\n〇〇 様\n\nいつもお世話になっております。\n\n" .
        ($t ?: '（ご用件）') . "につきまして、ご連絡いたしました。\nお手数をおかけしますが、ご確認のほどよろしくお願いいたします。\n\n何卒よろしくお願い申し上げます。";
}
function demo_summary(string $t): string
{
    $ss = demo_sentences($t);
    if (count($ss) <= 1) return "要約する本文を貼り付けてください。複数の文に分けて要点を抽出します。";
    $step = (int) ceil(count($ss) / 4);
    $pick = [];
    foreach ($ss as $i => $s) if ($i % max(1, $step) === 0) $pick[] = $s;
    $pick = array_slice($pick, 0, 5);
    return "【要約】\n" . implode("\n", array_map(fn($s) => '・' . $s, $pick)) .
        "\n\n（全" . count($ss) . "文から主要な" . count($pick) . "点を抽出しました）";
}
function demo_polish(string $t): string
{
    $r = strtr($t, ['だ。' => 'です。', 'する。' => 'いたします。', 'した。' => 'いたしました。', 'して下さい' => 'してください', '思う' => '存じます', 'すみません' => '恐れ入ります']);
    return "【丁寧に整えた例】\n" . $r . "\n\n（語尾や定型表現をビジネス向けに調整しました。文脈に合わせて微調整してください）";
}
function demo_copy(string $t): string
{
    $kw = array_values(array_filter(preg_split('/[\s、,　]+/u', $t)));
    if (!$kw) $kw = ['新サービス'];
    $k = $kw[0]; $a = implode('・', $kw);
    $lines = [
        "{$k}を、もっと身近に。",
        "はじめよう、{$k}のある毎日。",
        "{$a} ── その先の体験へ。",
        "{$k}が、あなたの一手になる。",
        "小さく始めて、大きく広がる。{$k}。",
    ];
    $out = "【キャッチコピー案】\n";
    foreach ($lines as $i => $c) $out .= ($i + 1) . '. ' . $c . "\n";
    return rtrim($out);
}
function demo_bullets(string $t): string
{
    $lines = array_values(array_filter(array_map('trim', preg_split('/[\n、。]/u', $t))));
    if (!$lines) return "箇条書きにしたい内容を入力してください。";
    return implode("\n", array_map(fn($l) => '・' . $l, $lines));
}
