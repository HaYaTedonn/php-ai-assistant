<?php
/** 設定サンプル。config.php にコピーして編集してください。 */
return [
    'db' => ['driver'=>'mysql','host'=>'localhost','port'=>3306,'name'=>'aiassist','user'=>'your_db_user','pass'=>'your_db_password','charset'=>'utf8mb4'],
    'session_name' => 'aiassist_sess',
    // ▼ AIプロバイダ設定（サーバー側にのみ保持。ブラウザには出さない）
    //   api_key を空にすると「デモモード（サーバー側の簡易応答）」で動作します。
    'ai' => [
        'provider' => 'openai',   // 'openai' or 'anthropic'
        'api_key'  => '',          // 例: sk-... / sk-ant-...（空ならデモモード）
        'model'    => '',          // 空なら既定モデル
    ],
];
