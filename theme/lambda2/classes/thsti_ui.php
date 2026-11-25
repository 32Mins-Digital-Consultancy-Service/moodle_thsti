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

namespace theme_lambda2;

use moodle_url;
use stdClass;

/**
 * Shared shell (head, sidebar, top bar, scripts) for the BRIC-THSTI learner pages:
 * my/studentdashboard.php and course/course_overview.php.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class thsti_ui {

    /** URL of a learner page. */
    public static function url(string $path, array $params = []): string {
        return (new moodle_url($path, $params))->out(false);
    }

    /** A visitor who is not logged in (or the guest user): sees the public shell, no learner menu. */
    public static function is_visitor(): bool {
        return !isloggedin() || isguestuser();
    }

    /** Where "Dashboard" points for the current user. */
    public static function dashboard_url(): string {
        if (self::is_visitor()) {
            return self::url('/');
        }
        if (hook_callbacks::is_student()) {
            return self::url(hook_callbacks::STUDENT_DASHBOARD);
        }
        return hook_callbacks::is_faculty() ? self::url(hook_callbacks::FACULTY_DASHBOARD) : self::url('/my/');
    }

    /** Course overview page URL. */
    public static function overview_url(int $courseid): string {
        return self::url('/course/course_overview.php', ['id' => $courseid]);
    }

    /** Course image: the course's own image, else one of the theme's stock images (fixed per course). */
    public static function course_image(stdClass $course): string {
        global $CFG;
        $context = \context_course::instance($course->id);
        $files = get_file_storage()->get_area_files($context->id, 'course', 'overviewfiles', 0, 'sortorder', false);
        foreach ($files as $file) {
            if ($file->is_valid_image()) {
                return moodle_url::make_pluginfile_url($file->get_contextid(), $file->get_component(),
                    $file->get_filearea(), null, $file->get_filepath(), $file->get_filename())->out(false);
            }
        }
        return $CFG->wwwroot . '/theme/lambda2/pix/assets/course-' . ($course->id % 3 + 1) . '.jpg';
    }

    /** Course title with the part before " (" in bold, as in the design ("PROTECT (Program ...)"). */
    public static function course_title_html(string $fullname): string {
        $name = format_string($fullname);
        $pos = strpos($name, ' (');
        if ($pos === false) {
            return '<strong>' . $name . '</strong>';
        }
        return '<strong>' . substr($name, 0, $pos) . '</strong>' . substr($name, $pos);
    }

    /** The current user's enrolled courses (site course excluded), keyed by id. */
    public static function my_courses(): array {
        global $USER;
        $courses = enrol_get_users_courses($USER->id, true, ['enablecompletion', 'startdate', 'enddate']);
        unset($courses[SITEID]);
        return $courses;
    }

    /**
     * Activities the learner still has to complete, in course order (first = "up next").
     *
     * @param array $courses enrolled courses
     * @param int $limit max items
     * @return array of objects: name, url, coursename, courseid, iconurl, expected (timestamp or 0)
     */
    public static function pending_activities(array $courses, int $limit = 5): array {
        global $USER, $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $out = [];
        foreach ($courses as $course) {
            if (empty($course->enablecompletion)) {
                continue;
            }
            $completion = new \completion_info($course);
            $modinfo = get_fast_modinfo($course, $USER->id);
            foreach ($modinfo->get_cms() as $cm) {
                if (!$cm->uservisible || empty($cm->url) || $cm->completion == COMPLETION_TRACKING_NONE || $cm->is_stealth()) {
                    continue;
                }
                $state = $completion->get_data($cm, false, $USER->id)->completionstate;
                if ($state == COMPLETION_COMPLETE || $state == COMPLETION_COMPLETE_PASS) {
                    continue;
                }
                $out[] = (object)[
                    'name' => $cm->get_formatted_name(),
                    'url' => $cm->url->out(false),
                    'coursename' => format_string($course->fullname),
                    'courseid' => (int)$course->id,
                    'iconurl' => $cm->get_icon_url()->out(false),
                    'expected' => (int)$cm->completionexpected,
                ];
                if (count($out) >= $limit) {
                    return $out;
                }
            }
        }
        return $out;
    }

    /**
     * Calendar events for the learner's courses, the site and the user, between now and now + $days.
     *
     * @return array of objects: name, timestart, timeduration, coursename, url, eventtype
     */
    public static function upcoming_events(array $courses, int $days = 60, int $limit = 50): array {
        global $DB, $USER;
        $courseids = array_merge([SITEID], array_keys($courses));
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'ec');
        $params += ['uid' => $USER->id, 'from' => time() - HOURSECS, 'to' => time() + $days * DAYSECS];
        $rows = $DB->get_records_sql("
            SELECT e.id, e.name, e.timestart, e.timeduration, e.courseid, e.eventtype, e.modulename, e.instance
              FROM {event} e
             WHERE e.visible = 1 AND e.timestart BETWEEN :from AND :to
               AND (e.courseid $insql OR (e.eventtype = 'user' AND e.userid = :uid))
          ORDER BY e.timestart ASC", $params, 0, $limit);
        $out = [];
        foreach ($rows as $e) {
            $url = new moodle_url('/calendar/view.php', ['view' => 'day', 'time' => $e->timestart]);
            if ($e->modulename && $e->instance && isset($courses[$e->courseid])) {
                $cms = get_fast_modinfo($courses[$e->courseid])->get_instances_of($e->modulename);
                if (isset($cms[$e->instance])) {
                    if (!$cms[$e->instance]->uservisible) {
                        continue;
                    }
                    $url = $cms[$e->instance]->url ?? $url;
                }
            }
            $out[] = (object)[
                'name' => format_string($e->name),
                'timestart' => (int)$e->timestart,
                'timeduration' => (int)$e->timeduration,
                'coursename' => isset($courses[$e->courseid]) ? format_string($courses[$e->courseid]->fullname) : '',
                'url' => $url->out(false),
                'eventtype' => $e->eventtype,
            ];
        }
        return $out;
    }

    /**
     * Subject discussion forums (all forums except Announcements) the learner can see, per course.
     *
     * @return array of objects: id, cmid, name, intro, url, posturl, courseid, coursename, discussions
     */
    public static function discussion_forums(array $courses): array {
        global $DB;
        $out = [];
        foreach ($courses as $course) {
            foreach (get_fast_modinfo($course)->get_instances_of('forum') as $cm) {
                if (!$cm->uservisible) {
                    continue;
                }
                $forum = $DB->get_record('forum', ['id' => $cm->instance], 'id, type, intro, introformat');
                if (!$forum || $forum->type === 'news') {
                    continue;
                }
                $out[] = (object)[
                    'id' => (int)$forum->id,
                    'cmid' => (int)$cm->id,
                    'name' => $cm->get_formatted_name(),
                    'intro' => shorten_text(html_to_text(format_text($forum->intro, $forum->introformat,
                        ['context' => $cm->context]), 0, false), 160),
                    'url' => $cm->url->out(false),
                    'posturl' => self::url('/mod/forum/post.php', ['forum' => $forum->id]),
                    'courseid' => (int)$course->id,
                    'coursename' => format_string($course->fullname),
                    'discussions' => $DB->count_records('forum_discussions', ['forum' => $forum->id]),
                ];
            }
        }
        return $out;
    }

    /**
     * Latest discussions in the given subject forums.
     *
     * @return array of objects: subject, url, author, timemodified, replies, forumname, coursename
     */
    public static function recent_discussions(array $forums, int $limit = 5): array {
        global $DB;
        if (!$forums) {
            return [];
        }
        $byid = [];
        foreach ($forums as $f) {
            $byid[$f->id] = $f;
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($byid), SQL_PARAMS_NAMED, 'f');
        $rows = $DB->get_records_sql("
            SELECT d.id, d.name, d.forum, d.timemodified, d.userid,
                   (SELECT COUNT(p.id) - 1 FROM {forum_posts} p WHERE p.discussion = d.id) AS replies
              FROM {forum_discussions} d
             WHERE d.forum $insql
          ORDER BY d.timemodified DESC", $params, 0, $limit);
        $users = $rows ? $DB->get_records_list('user', 'id', array_unique(array_column($rows, 'userid'))) : [];
        $out = [];
        foreach ($rows as $d) {
            $out[] = (object)[
                'subject' => format_string($d->name),
                'url' => self::url('/mod/forum/discuss.php', ['d' => $d->id]),
                'author' => isset($users[$d->userid]) ? fullname($users[$d->userid]) : '',
                'timemodified' => (int)$d->timemodified,
                'replies' => max(0, (int)$d->replies),
                'forumname' => $byid[$d->forum]->name,
                'coursename' => $byid[$d->forum]->coursename,
            ];
        }
        return $out;
    }

    /**
     * Whether the local_accessibility plugin is installed and on. Our standalone pages never run the
     * header/footer hooks it uses (and it skips the 'embedded' layout), so they add its pieces themselves.
     */
    public static function a11y_ready(): bool {
        global $CFG;
        if (!empty($CFG->local_accessibility_disabled) || !empty($CFG->upgraderunning)
                || !class_exists('\local_accessibility\preferences') || !get_config('local_accessibility', 'version')) {
            return false;
        }
        try {
            return (bool)\local_accessibility\preferences::enabled_ids();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Attributes for the <html> tag: lang plus the visitor's accessibility settings (text size, colours, ...). */
    public static function html_attributes(): string {
        $attrs = ['lang' => current_language()];
        if (self::a11y_ready()) {
            try {
                $attrs += \local_accessibility\preferences::html_attributes();
            } catch (\Throwable $e) {
                debugging('local_accessibility attributes: ' . $e->getMessage(), DEBUG_DEVELOPER);
            }
        }
        $out = '';
        foreach ($attrs as $name => $value) {
            $out .= ' ' . s($name) . '="' . s($value) . '"';
        }
        return $out;
    }

    /** Accessibility stylesheet, uploaded-font rule, panel script and Moodle's head JS (M.cfg) - inside <head>. */
    public static function a11y_head(): string {
        global $PAGE, $OUTPUT;
        if (!self::a11y_ready()) {
            return '';
        }
        $prefs = '\local_accessibility\preferences';
        $html = '<link rel="stylesheet" href="' . s(self::url('/local/accessibility/styles.css',
            ['v' => get_config('local_accessibility', 'version')])) . '">'
            // The panel takes its colours from the theme's Bootstrap variables, which these pages do not load:
            // use lambda2's values so it looks the same as on Moodle's own pages (yellow header).
            . '<style>:root{--bs-primary:#f9bf3b;--bs-primary-rgb:249,191,59;--bs-border-color:#dee2e6;}</style>'
            // Its icons are Font Awesome and its buttons Bootstrap .btn, neither loaded here: add the icon font and
            // style the launcher (yellow rounded square, dark icon) and the panel buttons like Moodle's pages.
            . '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">'
            . '<style>' . self::A11Y_CSS . '</style>';
        if ($prefs::is_enabled('font') && str_starts_with((string)$prefs::get('font'), 'up_')) {
            $css = \local_accessibility\local\fonts::face_css($prefs::get('font'));
            if ($css !== '') {
                $html .= '<style>' . $css . '</style>';
            }
        }
        $PAGE->requires->js_call_amd('local_accessibility/panel', 'init', [[
            'guest' => $prefs::uses_cookie(),
            'cookie' => $prefs::COOKIE,
            'cookieattributes' => \local_accessibility\colour_mode::cookie_attributes(),
            'coredark' => \local_accessibility\colour_mode::core_dark_available(),
            'shortcut' => \local_accessibility\hook_callbacks::shortcut_enabled(),
            'initialised' => !$prefs::uses_cookie() && get_user_preferences('local_accessibility_initialised'),
        ]]);
        return $html . $PAGE->requires->get_head_code($PAGE, $OUTPUT);
    }

    /** The accessibility launcher + panel and Moodle's end-of-page JS (runs the panel script) - before </body>. */
    public static function a11y_footer(): string {
        global $PAGE, $OUTPUT;
        if (!self::a11y_ready()) {
            return '';
        }
        // Top-of-body code first: it loads javascript-static.js (M.util), which the end code relies on.
        return $PAGE->requires->get_top_of_body_code($OUTPUT)
            . $OUTPUT->render(new \local_accessibility\output\panel())
            . $PAGE->requires->get_end_code();
    }

    /** <head> contents: meta, title, favicon, font and the shared CSS. */
    public static function head(string $title): string {
        global $OUTPUT;
        return '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . s($title) . ' | BRIC-THSTI LMS</title>'
            . '<link rel="icon" href="' . s($OUTPUT->favicon()->out(false)) . '">'
            . '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
            . '<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">'
            . '<style>' . self::CSS . '</style>'
            . self::a11y_head();
    }

    /** Learner sidebar items: key => [label, url, svg path]. Visitors get the public menu. */
    public static function sidebar_items(): array {
        if (self::is_visitor()) {
            return [
                'home' => ['Home', self::url('/'), '<path d="M12 3l9 8h-3v9h-5v-6h-2v6H6v-9H3l9-8z"/>'],
                'courses' => ['Courses', self::url('/course/index.php'), '<path d="M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm2 5v2h8V7H8zm0 4v2h8v-2H8zm0 4v2h5v-2H8z"/>'],
                'help' => ['Help', self::url('/') . '#faq', '<path d="M5 2h14a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm6 13v2h2v-2h-2zm1-9a3.5 3.5 0 0 0-3.5 3.5h2A1.5 1.5 0 1 1 12 11a1 1 0 0 0-1 1v2h2v-1.2A3.5 3.5 0 0 0 12 6z"/>'],
                'login' => ['Log in', self::url('/login/index.php'), '<path d="M10 17l1.4-1.4-2.6-2.6H20v-2H8.8l2.6-2.6L10 7l-5 5 5 5zM4 3h8v2H4v14h8v2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/>'],
            ];
        }
        return [
            'dashboard' => ['Dashboard', self::dashboard_url(), '<path d="M4 3h16a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1zm3 10v4h2v-4H7zm4-6v10h2V7h-2zm4 3v7h2v-7h-2z"/>'],
            'courses' => ['Courses', self::url('/my/allcourses.php'), '<path d="M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm2 5v2h8V7H8zm0 4v2h8v-2H8zm0 4v2h5v-2H8z"/>'],
            'forum' => ['Academic Forum', self::url('/my/forum.php'), '<path d="M3 4h13a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H9l-4 3v-3H3a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zm18 4h1a1 1 0 0 1 1 1v10l-3-2.5h-8a2 2 0 0 1-2-2V16h7a3 3 0 0 0 3-3V8z"/>'],
            'alerts' => ['Alerts', self::url('/message/output/popup/notifications.php'), '<path d="M12 2a10 10 0 1 1-4.47 18.95L2 22l1.07-5.4A10 10 0 0 1 12 2zm-4 9a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm4 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3zm4 0a1.5 1.5 0 1 0 0 3 1.5 1.5 0 0 0 0-3z"/>'],
            'schedule' => ['Calendar', self::url('/calendar/view.php', ['view' => 'month']), '<path d="M7 2h2v2h6V2h2v2h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2V2zm-2 8v10h14V10H5z"/>'],
            'settings' => ['Settings', self::url('/user/preferences.php'), '<path d="M19.4 13a7.5 7.5 0 0 0 0-2l2.1-1.6-2-3.4-2.5 1a7.6 7.6 0 0 0-1.7-1L15 3h-4l-.4 2.9a7.6 7.6 0 0 0-1.7 1l-2.5-1-2 3.4L6.6 11a7.5 7.5 0 0 0 0 2l-2.1 1.6 2 3.4 2.5-1c.5.4 1.1.7 1.7 1L11 21h4l.4-2.9c.6-.3 1.2-.6 1.7-1l2.5 1 2-3.4L19.4 13zM13 15.5a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7z"/>'],
            'help' => ['Help', self::url('/my/help.php'), '<path d="M5 2h14a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2zm6 13v2h2v-2h-2zm1-9a3.5 3.5 0 0 0-3.5 3.5h2A1.5 1.5 0 1 1 12 11a1 1 0 0 0-1 1v2h2v-1.2A3.5 3.5 0 0 0 12 6z"/>'],
        ];
    }

    /** Left sidebar. $active: dashboard|courses|forum|alerts|schedule (Calendar)|settings|help. */
    public static function sidebar(string $active, ?array $override = null): string {
        global $CFG;
        $assets = $CFG->wwwroot . '/theme/lambda2/pix/assets';
        $items = $override ?? self::sidebar_items();
        $html = '<aside class="sidebar thsti-sidebar" id="sidebar"><a class="brand" href="' . s($CFG->wwwroot) . '/">'
            . '<img src="' . s($assets) . '/bric.png" alt="BRIC"><img src="' . s($assets) . '/thsti.jpg" alt="THSTI"></a>'
            . '<div class="menu-label">MENU</div><nav class="menu">';
        foreach ($items as $key => [$label, $href, $icon]) {
            $html .= '<a' . ($key === $active ? ' class="active" aria-current="page"' : '') . ' href="' . s($href) . '">'
                . '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' . $icon . '</svg>' . $label . '</a>';
        }
        return $html . '</nav></aside>';
    }

    /** Faculty sidebar items: the learner menu with the faculty dashboard as "Dashboard". */
    public static function faculty_sidebar_items(): array {
        $items = self::sidebar_items();
        $items['dashboard'][1] = self::url(hook_callbacks::FACULTY_DASHBOARD);
        return $items;
    }

    /**
     * Sidebar for Moodle's own course / activity pages (course.mustache, incourse.mustache), with a
     * mobile toggle. Styled by theme/lambda2/scss/thsti.scss (.thsti-sidebar), not by self::CSS.
     */
    public static function course_shell(): string {
        global $PAGE;
        $items = hook_callbacks::is_faculty() ? self::faculty_sidebar_items() : null;
        $courseid = (int)($PAGE->course->id ?? 0);
        $config = json_encode([
            'courseurl' => $courseid > SITEID ? self::url('/course/view.php', ['id' => $courseid]) : '',
            'oncourse' => strpos((string)$PAGE->pagetype, 'course-view-') === 0,
            'query' => optional_param('thstiq', '', PARAM_TEXT),
        ]);
        // The ticketing plugin's pages belong to "Academic Forum", other course pages to "Courses".
        $active = strpos((string)$PAGE->pagetype, 'local-coursetickets') === 0 ? 'forum' : 'courses';
        return self::sidebar($active, $items)
            . '<button type="button" class="thsti-sidebar-toggle" id="thstiSidebarToggle" aria-label="Open menu" aria-controls="sidebar">'
            . '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>'
            . '<script>(function(){var b=document.getElementById("thstiSidebarToggle"),s=document.getElementById("sidebar");'
            . 'b.addEventListener("click",function(e){e.stopPropagation();s.classList.toggle("open");});'
            . 'document.addEventListener("click",function(e){if(!e.target.closest("#sidebar")){s.classList.remove("open");}});'
            . 'var cfg=' . $config . ';'
            . 'function init(){var row=document.querySelector("#main-header #header-logo .row");if(!row||!cfg.courseurl){return;}'
            . 'var f=document.createElement("form");f.className="thsti-topic-search";f.setAttribute("role","search");f.action=cfg.courseurl.split("?")[0];'
            . 'f.innerHTML=\'<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.2" y2="16.2"/></svg>\''
            . '+\'<input type="search" name="thstiq" placeholder="Search topic" aria-label="Search topic in this course" autocomplete="off">\''
            . '+\'<input type="hidden" name="id">\';'
            . 'f.querySelector("[name=id]").value=new URL(cfg.courseurl,location.href).searchParams.get("id");'
            . 'row.insertBefore(f,row.firstChild);var q=f.querySelector("[name=thstiq]");q.value=cfg.query||"";'
            . 'if(!cfg.oncourse){return;}'
            . 'f.addEventListener("submit",function(e){e.preventDefault();filter(q.value);});'
            . 'q.addEventListener("input",function(){filter(q.value);});if(q.value){filter(q.value);}}'
            . 'function filter(term){term=(term||"").trim().toLowerCase();var any=false;'
            . 'document.querySelectorAll(".course-content li.section, .course-content .course-section").forEach(function(sec){'
            . 'var acts=sec.querySelectorAll("li.activity");var title=(sec.querySelector(".sectionname")||{}).textContent||"";'
            . 'var secmatch=term&&title.toLowerCase().indexOf(term)!==-1;var hits=0;'
            . 'acts.forEach(function(a){var t=a.textContent.toLowerCase();var ok=!term||secmatch||t.indexOf(term)!==-1;a.style.display=ok?"":"none";if(ok&&term){hits++;}});'
            . 'var show=!term||secmatch||hits>0;sec.style.display=show?"":"none";'
            . 'if(term&&show){any=true;var c=sec.querySelector(".course-content-item-content.collapse");if(c&&!c.classList.contains("show")){c.classList.add("show");'
            . 'var t=sec.querySelector("[data-bs-toggle=collapse],[data-toggle=collapse]");if(t){t.classList.remove("collapsed");t.setAttribute("aria-expanded","true");}}}});'
            . 'var msg=document.getElementById("thstiTopicEmpty"),cc=document.querySelector(".course-content");'
            . 'if(term&&!any&&cc){if(!msg){msg=document.createElement("div");msg.id="thstiTopicEmpty";msg.className="thsti-topic-empty";cc.parentNode.insertBefore(msg,cc);}'
            . 'msg.textContent="No topic matches “"+term+"”.";msg.style.display="";}else if(msg){msg.style.display="none";}}'
            . 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",init);}else{init();}'
            . '})();</script>';
    }

    /** Top bar: menu button (mobile), course search, notifications bell, user menu. */
    public static function topbar(): string {
        global $USER, $DB, $PAGE, $CFG;
        if (self::is_visitor()) {
            // Public header: search + Log in (+ Sign up when self-registration is on). No notifications or profile.
            return '<header class="topbar">'
                . '<button class="hamburger" id="menuBtn" aria-label="Open menu"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>'
                . '<form class="search" action="' . s(self::url('/course/search.php')) . '" method="get" role="search">'
                . '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.2" y2="16.2"/></svg>'
                . '<input type="search" name="search" id="courseSearch" placeholder="Search for Courses" autocomplete="off" aria-label="Search for courses">'
                . '<div class="search-results" id="searchResults"></div></form>'
                . (!empty($CFG->registerauth) ? '<a class="top-signup" href="' . s(self::url('/login/signup.php')) . '">Sign up</a>' : '')
                . '<a class="top-login" href="' . s(self::url('/login/index.php')) . '">Log in'
                . '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg></a>'
                . '</header>';
        }
        $unread = $DB->count_records_select('notifications', 'useridto = :uid AND timeread IS NULL', ['uid' => $USER->id]);
        $pic = (new \user_picture($USER))->get_url($PAGE)->out(false);
        return '<header class="topbar">'
            . '<button class="hamburger" id="menuBtn" aria-label="Open menu"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>'
            . '<form class="search" action="' . s(self::url('/course/search.php')) . '" method="get" role="search">'
            . '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.2" y2="16.2"/></svg>'
            . '<input type="search" name="search" id="courseSearch" placeholder="Search for Courses" autocomplete="off" aria-label="Search for courses">'
            . '<div class="search-results" id="searchResults"></div></form>'
            . '<a class="icon-btn" href="' . s(self::url('/message/output/popup/notifications.php')) . '" aria-label="Notifications">'
            . '<svg width="19" height="19" viewBox="0 0 24 24" fill="currentColor"><path d="M12 22a2.5 2.5 0 0 0 2.45-2h-4.9A2.5 2.5 0 0 0 12 22zm7-6V11a7 7 0 0 0-5.5-6.84V3a1.5 1.5 0 0 0-3 0v1.16A7 7 0 0 0 5 11v5l-2 2v1h18v-1l-2-2z"/></svg>'
            . ($unread ? '<span class="dot"></span>' : '') . '</a>'
            . '<div class="user"><button class="user-btn" id="userBtn" aria-haspopup="true" aria-expanded="false">'
            . '<img src="' . s($pic) . '" alt=""><span class="who"><span class="nm">' . s(fullname($USER)) . '</span>'
            . '<span class="rl">' . (is_siteadmin() ? 'Administrator' : (hook_callbacks::is_faculty() ? 'Faculty' : 'Learner')) . '</span></span>'
            . '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="6 9 12 15 18 9"/></svg></button>'
            . '<div class="user-menu" id="userMenu"><div class="nm">' . s(fullname($USER)) . '</div><div class="em">' . s($USER->email) . '</div><hr>'
            . '<a href="' . s(self::url('/user/profile.php', ['id' => $USER->id])) . '">Profile</a>'
            . '<a href="' . s(self::url('/user/preferences.php')) . '">Preferences</a><hr>'
            . '<a href="' . s(self::url('/login/logout.php', ['sesskey' => sesskey()])) . '">Log out</a></div></div>'
            . '</header>';
    }

    /** Shared script: mobile sidebar, user menu, as-you-type search over the user's courses. */
    public static function script(): string {
        global $USER, $DB;
        $courses = [];
        // Visitors search the visible catalogue; logged-in users their own courses.
        $list = self::is_visitor()
            ? $DB->get_records_select('course', 'id <> :site AND visible = 1', ['site' => SITEID], 'fullname', 'id, fullname', 0, 200)
            : enrol_get_users_courses($USER->id, true);
        foreach ($list as $c) {
            if ($c->id != SITEID) {
                $courses[] = ['name' => format_string($c->fullname), 'url' => self::overview_url($c->id)];
            }
        }
        return '<script>(function(){'
            . 'var sidebar=document.getElementById("sidebar"),userBtn=document.getElementById("userBtn"),userMenu=document.getElementById("userMenu");'
            . 'document.getElementById("menuBtn").addEventListener("click",function(e){e.stopPropagation();sidebar.classList.toggle("open");});'
            . 'if(userBtn){userBtn.addEventListener("click",function(e){e.stopPropagation();var o=userMenu.classList.toggle("open");userBtn.setAttribute("aria-expanded",o?"true":"false");});}'
            . 'var courses=' . json_encode($courses) . ',input=document.getElementById("courseSearch"),results=document.getElementById("searchResults");'
            . 'function esc(t){var d=document.createElement("div");d.textContent=t;return d.innerHTML;}'
            . 'input.addEventListener("input",function(){var q=this.value.trim().toLowerCase();if(q.length<2){results.classList.remove("open");return;}'
            . 'var hits=courses.filter(function(c){return c.name.toLowerCase().indexOf(q)!==-1;}).slice(0,6);'
            . 'results.innerHTML=hits.length?hits.map(function(c){return\'<a href="\'+esc(c.url)+\'">\'+esc(c.name)+"</a>";}).join(""):"<div>Press Enter to search all courses</div>";'
            . 'results.classList.add("open");});'
            . 'document.addEventListener("click",function(e){if(userBtn&&!e.target.closest(".user")){userMenu.classList.remove("open");userBtn.setAttribute("aria-expanded","false");}'
            . 'if(!e.target.closest(".search")){results.classList.remove("open");}if(!e.target.closest(".sidebar")){sidebar.classList.remove("open");}});'
            . 'document.addEventListener("keydown",function(e){if(e.key==="Escape"){if(userMenu){userMenu.classList.remove("open");}results.classList.remove("open");sidebar.classList.remove("open");}});'
            . 'document.querySelectorAll(".bar span[data-w]").forEach(function(el){requestAnimationFrame(function(){el.style.width=el.dataset.w+"%";});});'
            . '})();</script>'
            . self::a11y_footer();
    }

    /** local_accessibility launcher + panel buttons on pages without Bootstrap (see a11y_head()). */
    const A11Y_CSS = <<<'CSS'
html body .local-accessibility-launcher.btn {
    position: fixed; right: 24px; bottom: 70px; z-index: 777;
    display: inline-flex; align-items: center; justify-content: center;
    width: 56px; height: 46px; padding: 0; margin: 0;
    border: 0; border-radius: 8px; background: #f9bf3b; color: #111827;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.18); cursor: pointer; line-height: 1;
    transition: background 0.2s ease, transform 0.2s ease;
}
html body .local-accessibility-launcher.btn:hover { background: #f2b807; transform: translateY(-1px); }
html body .local-accessibility-launcher.btn:focus-visible { outline: 3px solid #102A5C; outline-offset: 2px; }
html body .local-accessibility-launcher .icon { font-size: 24px; width: auto; height: auto; margin: 0; color: #111827; }
.la-visually-hidden { position: absolute !important; width: 1px !important; height: 1px !important; padding: 0 !important;
    margin: -1px !important; overflow: hidden !important; clip: rect(0, 0, 0, 0) !important; white-space: nowrap !important; border: 0 !important; }
#local-accessibility-panel .btn { display: inline-flex; align-items: center; justify-content: center; gap: 4px;
    font: inherit; line-height: 1.4; cursor: pointer; text-decoration: none; }
#local-accessibility-panel .la-reset { background: transparent; color: #fff; border: 1px solid #fff; border-radius: 6px;
    padding: 2px 8px; font-size: 12.5px; opacity: 1; }
#local-accessibility-panel .la-reset:hover { background: rgba(255, 255, 255, 0.18); }
#local-accessibility-panel .icon { width: auto; height: auto; margin: 0 0 2px; }
CSS;

    /** Shared CSS for the shell and common components. */
    const CSS = <<<'CSS'
:root { --navy:#102A5C; --ink:#111827; --body:#1F2937; --muted:#4B5563; --line:#E5E7EB; --page:#F3F4F6; --soft:#F5F6F8;
    --yellow:#FFC72C; --green:#7AC943; --teal:#2E7D9A; --radius:10px; }
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family:'Manrope','Segoe UI',Tahoma,sans-serif; background:var(--page); color:var(--ink); font-size:15px; line-height:1.5; }
a { color:inherit; text-decoration:none; }
.top-login, .top-signup { display:inline-flex; align-items:center; gap:8px; font-weight:700; font-size:13px; padding:9px 16px; border-radius:8px; white-space:nowrap; }
.top-login { background:var(--navy); color:#fff; }
.top-login:hover { background:#1B3A73; color:#fff; }
.top-signup { border:1px solid var(--navy); color:var(--navy); background:#fff; }
.top-signup:hover { background:var(--soft); }
img { max-width:100%; }
.sidebar { position:fixed; inset:0 auto 0 0; width:260px; background:#fff; border-right:1px solid var(--line); padding:26px 18px; overflow-y:auto; overflow-x:hidden; z-index:50; transition:transform .25s ease; }
.brand { display:flex; align-items:center; justify-content:center; gap:8px; margin-bottom:38px; }
.brand img { height:40px; width:auto; max-width:calc(50% - 4px); object-fit:contain; }
.menu-label { font-size:11px; letter-spacing:.6px; color:var(--muted); font-weight:600; margin:0 0 12px 4px; }
.menu a { display:flex; align-items:center; gap:12px; padding:11px 14px; border-radius:10px; color:var(--body); font-size:15px; font-weight:500; margin-bottom:6px; transition:background .2s; }
.menu a svg { width:19px; height:19px; flex:0 0 19px; }
.menu a:hover { background:var(--soft); }
.menu a.active { background:var(--soft); color:var(--navy); font-weight:700; box-shadow:inset 0 0 0 1px var(--line); }
.main { margin-left:260px; padding:22px 26px 40px; min-height:100vh; }
.topbar { display:flex; align-items:center; gap:18px; background:#fff; border-radius:16px; padding:12px 18px; margin-bottom:22px; box-shadow:0 1px 3px rgba(16,24,40,.06), 0 1px 2px rgba(16,24,40,.04); }
.hamburger { display:none; background:none; border:0; cursor:pointer; color:var(--ink); }
.search { position:relative; flex:1; }
.search svg { position:absolute; left:14px; top:50%; transform:translateY(-50%); color:var(--ink); }
.search input { width:100%; height:42px; border:1px solid var(--line); border-radius:10px; background:#F7FAFC; padding:0 16px 0 42px; font:inherit; font-size:14px; outline:none; }
.search input:focus { background:#fff; border-color:#CBD5E1; box-shadow:0 0 0 2px rgba(16,42,92,.15); }
.search-results { position:absolute; top:calc(100% + 6px); left:0; right:0; background:#fff; border-radius:10px; box-shadow:0 10px 30px rgba(0,0,0,.12); overflow:hidden; z-index:60; display:none; }
.search-results a, .search-results div { display:block; padding:10px 16px; font-size:13px; border-bottom:1px solid var(--soft); }
.search-results a:hover { background:var(--soft); }
.icon-btn { position:relative; display:inline-flex; color:var(--ink); }
.icon-btn .dot { position:absolute; top:-2px; right:-2px; width:8px; height:8px; border-radius:50%; background:#EF4444; border:2px solid var(--page); }
.user { position:relative; }
.user-btn { display:flex; align-items:center; gap:10px; background:none; border:0; cursor:pointer; padding:5px 8px; border-radius:10px; font:inherit; color:var(--ink); text-align:left; }
.user-btn:hover { background:var(--page); }
.user-btn .who { display:flex; flex-direction:column; line-height:1.2; }
.user-btn .nm { font-size:14px; font-weight:700; }
.user-btn .rl { font-size:12px; color:var(--muted); }
.user-btn img { width:40px; height:40px; border-radius:50%; object-fit:cover; border:1px solid var(--line); }
.user-menu { position:absolute; right:0; top:calc(100% + 10px); width:220px; background:#fff; border-radius:8px; box-shadow:0 10px 30px rgba(0,0,0,.14); padding:16px; display:none; z-index:60; }
.user-menu.open, .search-results.open { display:block; }
.user-menu .nm { font-weight:700; font-size:14px; }
.user-menu .em { font-size:12px; color:var(--muted); margin-bottom:12px; word-break:break-all; }
.user-menu hr { border:0; border-top:1px solid var(--line); margin:10px 0; }
.user-menu a { display:block; font-size:13px; color:var(--body); padding:5px 0; }
.user-menu a:hover { color:var(--navy); }
.panel { background:#fff; border-radius:var(--radius); padding:16px 18px 18px; border:1px solid var(--line); }
.panel h2 { font-size:17px; font-weight:700; color:var(--navy); }
.bar { height:6px; background:#EEF0F3; border-radius:4px; overflow:hidden; }
.bar span { display:block; height:100%; width:0; border-radius:4px; background:linear-gradient(90deg,var(--teal),var(--green)); transition:width .8s ease; }
.empty { background:#fff; border:1px dashed #D1D5DB; border-radius:8px; padding:22px 14px; text-align:center; color:var(--muted); font-size:14px; grid-column:1 / -1; }
.empty a { color:var(--navy); font-weight:700; text-decoration:underline; }
@media (max-width:860px) {
    .sidebar { transform:translateX(-100%); box-shadow:0 0 30px rgba(0,0,0,.15); }
    .sidebar.open { transform:none; }
    .main { margin-left:0; padding:14px 16px 30px; }
    .hamburger { display:inline-flex; }
    .user-btn .who { display:none; }
}
CSS;
}
