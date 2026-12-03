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

namespace theme_lambda2\output\mod_quiz;

use mod_quiz\quiz_attempt;
use moodle_url;
use single_button;

/**
 * BRIC-THSTI quiz renderer: on the review of a learner's own finished attempt, the "Finish review"
 * button becomes "Re-attempt" (starts a new attempt) whenever the quiz allows another attempt.
 *
 * @package   theme_lambda2
 * @copyright 2026 32Mins Digital Consultancy Services
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class renderer extends \mod_quiz\output\renderer {

    /**
     * "Re-attempt" when a new attempt is allowed, else Moodle's own "Finish review".
     * Used at the bottom of the review page and in the quiz navigation block.
     *
     * @param quiz_attempt $attemptobj
     * @return string HTML
     */
    public function finish_review_link(quiz_attempt $attemptobj) {
        $button = $this->reattempt_button($attemptobj);
        return $button ?? parent::finish_review_link($attemptobj);
    }

    /**
     * The Re-attempt button, or null when the learner cannot start another attempt now.
     *
     * Same checks as the quiz's own "Re-attempt quiz" button on its view page: the learner's own
     * finished attempt, the attempt capability, no unfinished attempt, and no access rule (attempt
     * limit, open/close dates, delay between attempts, ...) preventing a new one. Password and time
     * limit confirmations are still asked by mod/quiz/startattempt.php.
     *
     * @param quiz_attempt $attemptobj
     * @return string|null
     */
    protected function reattempt_button(quiz_attempt $attemptobj): ?string {
        global $CFG, $USER;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');

        if (!$attemptobj->is_own_attempt() || !$attemptobj->is_finished() || $attemptobj->is_preview()) {
            return null;
        }
        $quizobj = $attemptobj->get_quizobj();
        if (!has_capability('mod/quiz:attempt', $quizobj->get_context()) || !$quizobj->has_questions()) {
            return null;
        }
        $accessmanager = $quizobj->get_access_manager(time());
        if ($accessmanager->attempt_must_be_in_popup()) {
            return null;    // Secure window: keep Moodle's close button.
        }
        $quiz = $quizobj->get_quiz();
        if (quiz_get_user_attempt_unfinished($quiz->id, $USER->id)) {
            return null;
        }
        $attempts = quiz_get_user_attempts($quiz->id, $USER->id, 'finished', true);
        $lastattempt = $attempts ? end($attempts) : false;
        if ($accessmanager->prevent_access() || $accessmanager->prevent_new_attempt(count($attempts), $lastattempt)) {
            return null;
        }

        $button = new single_button(
            new moodle_url('/mod/quiz/startattempt.php', ['cmid' => $quizobj->get_cmid(), 'sesskey' => sesskey()]),
            get_string('reattempt', 'theme_lambda2'),
            'post',
            single_button::BUTTON_PRIMARY
        );
        $button->class = 'mod_quiz-next-nav thsti-reattempt';
        return $this->render($button);
    }
}
