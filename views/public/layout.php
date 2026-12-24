<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

defined('BASEPATH') || exit;
?>
<!DOCTYPE html>
<html lang="<?= $e($language) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $e($title) ?></title>
<style nonce="<?= $e($nonce) ?>">
:root{color-scheme:light dark;--bg:#f5f6f8;--card:#fff;--text:#1f2933;--soft:#52606d;--line:#d5dbe1;--main:#14663f;--maintext:#fff;--warn:#fff4d6;--bad:#fde8e8}
@media (prefers-color-scheme:dark){:root{--bg:#14181c;--card:#1f252b;--text:#eef1f4;--soft:#b3bdc7;--line:#3b454f;--main:#8fd6ae;--maintext:#0d2417;--warn:#4a3b10;--bad:#532222}}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--text);font:1rem/1.55 system-ui,sans-serif}
main{max-width:46rem;margin:2rem auto;padding:1.5rem;background:var(--card);border:1px solid var(--line);border-radius:.5rem;overflow-wrap:anywhere}
h1{font-size:1.4rem;line-height:1.3;margin:0 0 1rem}
h2{font-size:1.1rem;margin:1.5rem 0 .5rem}
.button{display:inline-block;padding:.6rem 1.1rem;border:1px solid var(--main);border-radius:.35rem;background:var(--main);color:var(--maintext);font:inherit;font-weight:600;text-decoration:none;cursor:pointer}
.plain{background:transparent;color:var(--text);border-color:var(--soft)}
.button:focus-visible,input:focus-visible,a:focus-visible{outline:3px solid var(--text);outline-offset:2px}
.soft{color:var(--soft)}
.note,.bad{padding:.75rem 1rem;border-radius:.35rem;background:var(--warn)}
.bad{background:var(--bad)}
.row{display:flex;flex-wrap:wrap;gap:.6rem;margin-top:1rem}
.row form{margin:0}
.choice{display:flex;gap:.75rem;padding:.75rem;border:1px solid var(--line);border-radius:.35rem;margin-bottom:.5rem;cursor:pointer}
.choice input{margin-top:.35rem}
dl{display:grid;grid-template-columns:auto 1fr;gap:.35rem 1.25rem;margin:0}
dt{color:var(--soft)}dd{margin:0}
.answers{display:block}.answers dt{margin-top:.9rem}.answers dd{white-space:pre-wrap}
fieldset{border:0;margin:0;padding:0}
@media (max-width:40rem){main{margin:0;border:0;border-radius:0;min-height:100vh}}
</style>
</head>
<body><main>
<h1><?= $e($title) ?></h1>
<?= $content ?>
</main></body>
</html>
