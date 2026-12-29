<?php

/*
	Question2Answer Plugin: Prevent Simultaneous Edits - save guard, lock release and lock API
	License: http://www.gnu.org/licenses/gpl.html
*/

require_once __DIR__ . '/qa-prevent-simultaneous-edits-lock.php';

// Refuses a save that would overwrite a change made after the editor was opened
class qa_prevent_simultaneous_edits_filter
{
	public function filter_question(&$question, &$errors, $oldquestion)
	{
		if (!empty($oldquestion['postid'])) {
			$error = qa_pse_check_unchanged((int) $oldquestion['postid'], qa_post_text('pse_base'));
			if ($error !== null) {
				$errors['content'] = $error;
			}
		}
	}

	public function filter_answer(&$answer, &$errors, $question, $oldanswer)
	{
		if (!empty($oldanswer['postid'])) {
			$error = qa_pse_check_unchanged((int) $oldanswer['postid'], qa_post_text('pse_base_' . (int) $oldanswer['postid']));
			if ($error !== null) {
				$errors['content'] = $error;
			}
		}
	}
}

// A saved edit frees the post for the next editor right away
class qa_prevent_simultaneous_edits_event
{
	public function process_event($event, $userid, $handle, $cookieid, $params)
	{
		if (($event === 'q_edit' || $event === 'a_edit') && $userid && !empty($params['postid'])) {
			qa_pse_release((int) $params['postid'], (int) $userid);
		}
	}
}

// edit-lock: heartbeat / status / release requests from an open editor page
class qa_prevent_simultaneous_edits_page
{
	public function match_request($request)
	{
		return $request === 'edit-lock';
	}

	public function process_request($request)
	{
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		$userid = qa_get_logged_in_userid();
		$postid = (int) qa_post_text('postid');
		if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$userid || $postid <= 0
			|| !qa_check_form_security_code('edit-lock', qa_post_text('code'))) {
			http_response_code(403);
			echo json_encode(array('ok' => false));
			exit;
		}
		$action = qa_post_text('action');
		if ($action === 'release') {
			qa_pse_release($postid, $userid);
			$holder = null;
		} elseif ($action === 'heartbeat' && $this->can_edit($postid, $userid)) {
			$holder = qa_pse_acquire($postid, $userid);
		} else {
			$holder = qa_pse_holder($postid);
		}
		echo json_encode(array(
			'ok' => true,
			'mine' => $holder !== null && $holder['userid'] === (int) $userid,
			'free' => $holder === null,
			'holder' => $holder !== null && $holder['userid'] !== (int) $userid ? qa_pse_handle($holder['userid']) : null,
		));
		exit;
	}

	// only the author or an editor may hold a post's lock
	private function can_edit($postid, $userid)
	{
		$owner = qa_db_read_one_value(qa_db_query_sub('SELECT userid FROM ^posts WHERE postid=#', $postid), true);
		return (int) $owner === (int) $userid || qa_get_logged_in_level() >= QA_USER_LEVEL_EDITOR;
	}
}
