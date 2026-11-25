<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * BRIC-THSTI course policies (public, no login): linked from the registration form's
 * Declaration & Consent section. Texts live in theme/lambda2/policies/<doc>.html.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use theme_lambda2\thsti_signup;
use theme_lambda2\thsti_ui;

$doc = optional_param('doc', 'terms', PARAM_ALPHA);
$docs = thsti_signup::POLICIES;
if (!isset($docs[$doc])) {
    $doc = 'terms';
}

$PAGE->set_context(context_system::instance());
$PAGE->set_url(new moodle_url('/theme/lambda2/policy.php', ['doc' => $doc]));

$body = file_get_contents(__DIR__ . '/policies/' . $doc . '.html');

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html<?php echo thsti_ui::html_attributes(); ?>>
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo s($docs[$doc]); ?> | BRIC-THSTI LMS</title>
<link rel="icon" href="<?php echo s($OUTPUT->favicon()->out(false)); ?>">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
* { box-sizing: border-box; }
body { margin: 0; background: #F4F4F4; color: #1F2937; font-family: 'Manrope', 'Segoe UI', Tahoma, sans-serif; font-size: 16px; line-height: 1.65; }
a { color: #102A5C; }
.top { background: #fff; border-bottom: 1px solid #E5E7EB; }
.top .in { max-width: 900px; margin: 0 auto; padding: 14px 20px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.top img { height: 36px; width: auto; }
.back { display: inline-flex; align-items: center; gap: 6px; margin-right: 10px; padding: 7px 12px 7px 8px; border-radius: 8px; border: 1px solid #D1D5DB; background: #fff; color: #102A5C; font-size: 13px; font-weight: 700; text-decoration: none; cursor: pointer; }
.back:hover { background: #F3F4F6; }
.tabs { margin-left: auto; display: flex; gap: 6px; flex-wrap: wrap; }
.tabs a { font-size: 13px; font-weight: 700; text-decoration: none; padding: 7px 12px; border-radius: 8px; color: #102A5C; }
.tabs a.on { background: #102A5C; color: #fff; }
.doc { max-width: 900px; margin: 28px auto; background: #fff; border-radius: 16px; padding: 40px 48px; box-shadow: 0 10px 40px rgba(16,42,92,.06); }
.pol-org { margin: 0; font-size: 14px; color: #6B7280; }
.pol-org strong { font-weight: 700; }
h1 { margin: 6px 0 4px; font-size: 30px; color: #102A5C; line-height: 1.25; }
.pol-sub { margin: 0; color: #4B5563; }
.pol-ver { margin: 6px 0 24px; font-size: 13px; color: #6B7280; padding-bottom: 20px; border-bottom: 1px solid #E5E7EB; }
h2 { font-size: 19px; color: #102A5C; margin: 28px 0 8px; }
ul { padding-left: 22px; margin: 8px 0; }
li { margin: 6px 0; }
.pol-table { width: 100%; border-collapse: collapse; margin: 18px 0; font-size: 15px; }
.pol-table th, .pol-table td { text-align: left; vertical-align: top; padding: 10px 14px; border: 1px solid #E5E7EB; }
.pol-table th { width: 30%; background: #F8FAFC; color: #102A5C; }
.foot { max-width: 900px; margin: 0 auto 32px; padding: 0 20px; display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; font-size: 14px; }
.btn { display: inline-block; background: #FFC72C; color: #111827; font-weight: 700; text-decoration: none; padding: 10px 18px; border-radius: 8px; border: 0; cursor: pointer; font: inherit; }
@media (max-width: 640px) { .doc { margin: 16px; padding: 24px 20px; } h1 { font-size: 24px; } .tabs { margin-left: 0; } }
@media print { .top, .foot, .back { display: none; } body { background: #fff; } .doc { box-shadow: none; margin: 0; } }
</style>
<?php echo thsti_ui::a11y_head(); ?>
</head>
<body>
<div class="top"><div class="in">
    <a class="back" id="thstiBack" href="<?php echo s($CFG->wwwroot); ?>/" aria-label="Go back"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>Back</a>
    <img src="<?php echo $CFG->wwwroot; ?>/theme/lambda2/pix/assets/bric.png" alt="BRIC">
    <img src="<?php echo $CFG->wwwroot; ?>/theme/lambda2/pix/assets/thsti.jpg" alt="THSTI">
    <nav class="tabs">
        <?php foreach ($docs as $key => $name) : ?>
            <a href="<?php echo s((new moodle_url('/theme/lambda2/policy.php', ['doc' => $key]))->out(false)); ?>"<?php echo $key === $doc ? ' class="on"' : ''; ?>><?php echo s($name); ?></a>
        <?php endforeach; ?>
    </nav>
</div></div>
<main class="doc"><?php echo $body; ?></main>
<div class="foot">
    <span>You can close this tab and return to the registration form.</span>
    <button class="btn" type="button" onclick="window.print()">Print</button>
</div>
<script>
// Back: previous page on this site; a policy opened in its own tab closes; otherwise the site home.
document.getElementById('thstiBack').addEventListener('click', function(e) {
    var sameSite = document.referrer && document.referrer.indexOf(location.origin) === 0;
    if (sameSite && history.length > 1) {
        e.preventDefault();
        history.back();
    } else if (window.opener && !window.opener.closed) {
        e.preventDefault();
        window.close();
    }
});
</script>
<?php echo thsti_ui::a11y_footer(); ?>
</body>
</html>
