<?php
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require_login();

/* ===================== POST ===================== */
if (is_post()) {
    csrf_check();
    $action = param('action');

    // --- メッセージ送信（AJAX / JSON）---
    if ($action === 'send') {
        $convId = (int) param('conversation_id');
        $text   = param('text');
        $qa     = param('qa');
        if ($text === '') json_out(['ok' => false, 'error' => 'empty']);
        if (mb_strlen($text) > 4000) json_out(['ok' => false, 'error' => 'too_long']);

        $isNew = false;
        if ($convId <= 0 || !DB::run('SELECT 1 FROM conversations WHERE id=?', [$convId])->fetch()) {
            $title = mb_substr($text, 0, 30);
            DB::run('INSERT INTO conversations (title) VALUES (?)', [$title]);
            $convId = (int) DB::conn()->lastInsertId();
            $isNew = true;
        }

        // これまでの履歴（応答生成の文脈に使用）
        $history = DB::run('SELECT role, body FROM messages WHERE conversation_id=? ORDER BY id', [$convId])->fetchAll();

        DB::run('INSERT INTO messages (conversation_id, role, body) VALUES (?, "user", ?)', [$convId, $text]);

        $reply = ai_reply($history, $text, isset(ACTION_LABELS[$qa]) ? $qa : '');

        DB::run('INSERT INTO messages (conversation_id, role, body) VALUES (?, "assistant", ?)', [$convId, $reply['text']]);
        DB::run('UPDATE conversations SET updated_at=NOW() WHERE id=?', [$convId]);

        json_out([
            'ok' => true,
            'conversation_id' => $convId,
            'is_new' => $isNew,
            'reply' => $reply['text'],
            'source' => $reply['source'],
        ]);
    }

    // --- 会話の削除（フォームPOST）---
    if ($action === 'delete') {
        DB::run('DELETE FROM conversations WHERE id=?', [(int) param('id')]);
        redirect('index.php');
    }
    redirect('index.php');
}

/* ===================== 表示 ===================== */
$conversations = DB::run('SELECT * FROM conversations ORDER BY updated_at DESC, id DESC')->fetchAll();

$cur = (int) param('c');
if ($cur <= 0 && $conversations) $cur = (int) $conversations[0]['id'];
$curConv = $cur ? DB::run('SELECT * FROM conversations WHERE id=?', [$cur])->fetch() : null;
$messages = $curConv ? DB::run('SELECT * FROM messages WHERE conversation_id=? ORDER BY id', [$cur])->fetchAll() : [];

$me = current_admin();
$mode = ai_mode();
$modeLabel = ['demo' => 'デモモード（サーバー側応答）', 'openai' => 'OpenAI 連携', 'anthropic' => 'Anthropic 連携'][$mode];
?><!DOCTYPE html>
<html lang="ja"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>業務アシスタント</title><link rel="stylesheet" href="assets/style.css"></head>
<body>
<div class="app">
  <aside class="sidebar">
    <div class="sb-top">
      <div class="logo">業務アシスタント<span>AI</span></div>
      <a class="newbtn" href="index.php">＋ 新しい会話</a>
    </div>
    <div class="convs">
      <?php foreach ($conversations as $c): ?>
        <div class="conv <?= $c['id'] == $cur ? 'on' : '' ?>">
          <a href="index.php?c=<?= (int)$c['id'] ?>" class="conv-link"><?= e($c['title']) ?></a>
          <form method="post" action="index.php" onsubmit="return confirm('この会話を削除しますか？')">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <button class="conv-del" title="削除">×</button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="sb-foot">
      <div class="mode"><?= e($modeLabel) ?></div>
      <div><?= e($me['name']) ?> ・ <a href="logout.php">ログアウト</a></div>
    </div>
  </aside>

  <main class="chat">
    <div class="msgs" id="msgs">
      <?php if (!$messages): ?>
        <div class="welcome">
          <div class="wtitle">なにをお手伝いしましょう？</div>
          <p>下のボタンから用途を選ぶか、メッセージを入力して送ってください。</p>
        </div>
      <?php else: foreach ($messages as $m): ?>
        <div class="m <?= $m['role'] === 'user' ? 'user' : 'bot' ?>">
          <div class="ic"><?= $m['role'] === 'user' ? '私' : 'AI' ?></div>
          <div class="bubble"><?= e($m['body']) ?></div>
        </div>
      <?php endforeach; endif; ?>
    </div>

    <div class="composer-wrap">
      <div class="quick" id="quick"></div>
      <form class="composer" id="composer">
        <textarea id="input" rows="1" placeholder="メッセージを入力（Enterで送信 / Shift+Enterで改行）"></textarea>
        <button class="send" id="send" type="submit" title="送信">→</button>
      </form>
      <div class="cfoot"><?= e($modeLabel) ?>　—　提案用ポートフォリオ・デモ ／ © 2026 鈴木颯</div>
    </div>
  </main>
</div>

<script>
const CSRF = "<?= e(csrf_token()) ?>";
let convId = <?= (int)$cur ?>;
let pendingQa = "";
const ACTIONS = [
  {id:"mail", label:"ビジネスメール作成", ph:"用件を入力（例：来週の打合せの日程調整をお願いしたい）"},
  {id:"summary", label:"議事録を要約", ph:"要約したい議事録・長文を貼り付けてください"},
  {id:"polish", label:"文章を丁寧に校正", ph:"丁寧にしたい文章を入力してください"},
  {id:"copy", label:"キャッチコピー", ph:"商品・サービスのキーワードを入力"},
  {id:"bullets", label:"箇条書きを整える", ph:"箇条書きにしたい内容を入力してください"},
];
const input = document.getElementById('input');
const msgs = document.getElementById('msgs');

document.getElementById('quick').innerHTML = ACTIONS.map(a => `<button type="button" class="qa" data-id="${a.id}">${a.label}</button>`).join('');
document.querySelectorAll('.qa').forEach(b => b.addEventListener('click', () => {
  pendingQa = b.dataset.id;
  const a = ACTIONS.find(x => x.id === b.dataset.id);
  input.placeholder = a.ph; input.focus();
}));

input.addEventListener('input', () => { input.style.height = 'auto'; input.style.height = Math.min(160, input.scrollHeight) + 'px'; });
input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); document.getElementById('composer').requestSubmit(); } });

function esc(s){ return (s==null?'':''+s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }
function addMsg(role, text, source){
  const w = document.querySelector('.welcome'); if (w) w.remove();
  const el = document.createElement('div'); el.className = 'm ' + (role === 'user' ? 'user' : 'bot');
  el.innerHTML = `<div class="ic">${role==='user'?'私':'AI'}</div><div class="bubble">${esc(text)}${source?`<span class="src">${esc(source)}</span>`:''}</div>`;
  msgs.appendChild(el); msgs.scrollTop = msgs.scrollHeight; return el;
}
function addTyping(){
  const el = document.createElement('div'); el.className = 'm bot typing-wrap';
  el.innerHTML = `<div class="ic">AI</div><div class="bubble typing"><i></i><i></i><i></i></div>`;
  msgs.appendChild(el); msgs.scrollTop = msgs.scrollHeight; return el;
}

document.getElementById('composer').addEventListener('submit', async e => {
  e.preventDefault();
  const text = input.value.trim(); if (!text) return;
  const qa = pendingQa; pendingQa = '';
  addMsg('user', text);
  input.value = ''; input.style.height = 'auto'; input.placeholder = 'メッセージを入力（Enterで送信 / Shift+Enterで改行）';
  const typing = addTyping();
  document.getElementById('send').disabled = true;
  try {
    const body = new URLSearchParams({ action:'send', conversation_id:convId, text, qa, _csrf:CSRF });
    const res = await fetch('index.php', { method:'POST', headers:{'X-CSRF-TOKEN':CSRF}, body });
    const d = await res.json();
    typing.remove();
    if (!d.ok) { addMsg('bot', '送信に失敗しました。もう一度お試しください。'); }
    else {
      addMsg('bot', d.reply, d.source);
      if (d.is_new) { convId = d.conversation_id; setTimeout(() => location.href = 'index.php?c=' + convId, 600); }
    }
  } catch (_) { typing.remove(); addMsg('bot', '通信エラーが発生しました。'); }
  document.getElementById('send').disabled = false;
});
msgs.scrollTop = msgs.scrollHeight;
</script>
</body></html>
