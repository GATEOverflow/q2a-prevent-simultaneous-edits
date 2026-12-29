<?php

/*
	Question2Answer Plugin: Prevent Simultaneous Edits - edit locks

	A lock lives only while its editor page is open: the page renews it every QA_PSE_HEARTBEAT
	seconds and releases it on save, cancel or close; an abandoned lock expires after QA_PSE_TTL.
	Saving is protected separately by qa_pse_check_unchanged(), so a lock is only a courtesy.
*/

if (!defined('QA_PSE_TTL')) {
	define('QA_PSE_TTL', 90);
	define('QA_PSE_HEARTBEAT', 30);
}

/**
 * Take or renew the edit lock of $postid for $userid in one atomic statement (a stale lock or
 * one already held by $userid is taken over). Returns the holder: ['userid' => .., 'age' => ..].
 */
function qa_pse_acquire($postid, $userid)
{
	qa_db_query_sub(
		'INSERT INTO ^edit_preventer (postid, accessed, userid) VALUES (#, NOW(), #) AS new '
		. 'ON DUPLICATE KEY UPDATE '
		// assignments run left to right: userid changes first, then accessed sees the new holder
		. 'userid = IF(^edit_preventer.accessed < NOW() - INTERVAL # SECOND OR ^edit_preventer.userid <=> new.userid, new.userid, ^edit_preventer.userid), '
		. 'accessed = IF(^edit_preventer.userid <=> new.userid, NOW(), ^edit_preventer.accessed)',
		$postid, $userid, QA_PSE_TTL
	);
	return qa_pse_holder($postid);
}

/** The current holder of $postid's lock (['userid', 'age' in seconds]) or null if none is active. */
function qa_pse_holder($postid)
{
	$row = qa_db_read_one_assoc(qa_db_query_sub(
		'SELECT userid, TIMESTAMPDIFF(SECOND, accessed, NOW()) AS age FROM ^edit_preventer WHERE postid=#',
		$postid
	), true);
	if (!$row || (int) $row['age'] >= QA_PSE_TTL) {
		return null;
	}
	return array('userid' => (int) $row['userid'], 'age' => (int) $row['age']);
}

function qa_pse_release($postid, $userid)
{
	qa_db_query_sub('DELETE FROM ^edit_preventer WHERE postid=# AND userid=#', $postid, $userid);
}

/** Fingerprint of what an edit form changes, to detect saves over someone else's newer edit. */
function qa_pse_fingerprint($postid)
{
	$post = qa_db_read_one_assoc(qa_db_query_sub(
		'SELECT BINARY title AS title, BINARY content AS content, format, tags, categoryid FROM ^posts WHERE postid=#',
		$postid
	), true);
	return $post ? md5(json_encode(array($post['title'], $post['content'], $post['format'], $post['tags'], $post['categoryid']))) : '';
}

/**
 * Refuse a save when the post changed after the editor was opened (fingerprint $base). A named
 * lock, held until the request ends, serialises concurrent saves of the same post so the
 * second one sees the first one's change. Returns an error message or null.
 */
function qa_pse_check_unchanged($postid, $base)
{
	if (!is_string($base) || $base === '') {
		return null;
	}
	$lock = qa_db_add_table_prefix('edit_save_') . (int) $postid;
	qa_db_read_one_value(qa_db_query_sub('SELECT GET_LOCK($, 10)', $lock), true);
	register_shutdown_function(function () use ($lock) {
		@qa_db_query_sub('SELECT RELEASE_LOCK($)', $lock);
	});
	if (qa_pse_fingerprint($postid) === $base) {
		return null;
	}
	$editor = qa_db_read_one_assoc(qa_db_query_sub(
		'SELECT u.handle FROM ^posts p LEFT JOIN ^users u ON u.userid=p.lastuserid WHERE p.postid=#',
		$postid
	), true);
	return qa_lang_sub('qa_prevent_sim_edits_lang/changed_meanwhile', isset($editor['handle']) ? $editor['handle'] : qa_lang('qa_prevent_sim_edits_lang/someone'));
}

/** Handle of $userid (or a placeholder). */
function qa_pse_handle($userid)
{
	$handle = qa_db_read_one_value(qa_db_query_sub('SELECT handle FROM ^users WHERE userid=#', $userid), true);
	return $handle !== null ? $handle : qa_lang('qa_prevent_sim_edits_lang/someone');
}
