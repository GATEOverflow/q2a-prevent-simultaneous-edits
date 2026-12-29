<?php

/*
	Question2Answer Plugin: Prevent Simultaneous Edits
	License: http://www.gnu.org/licenses/gpl.html

	While a post's editor is open, its lock tells others that someone is editing it (renewed by a
	heartbeat, released on save, cancel or close). Saving is guarded separately: the form carries
	a fingerprint of the post and a save over a newer change is refused.
*/

	class qa_html_theme_layer extends qa_html_theme_base {

		private $pse = null;

		function initialize() {
			qa_html_theme_base::initialize();
			if ($this->template !== 'question' || !qa_is_logged_in()) {
				return;
			}
			require_once QA_HTML_THEME_LAYER_DIRECTORY . 'qa-prevent-simultaneous-edits-lock.php';

			$target = null;
			if (isset($this->content['form_q_edit'], $this->content['q_view']['raw']['postid'])) {
				$target = array('postid' => (int) $this->content['q_view']['raw']['postid'], 'form' => 'form_q_edit', 'base' => 'pse_base');
			} elseif (isset($this->content['a_form']['id']) && preg_match('/^a(\d+)$/', $this->content['a_form']['id'], $m)
				&& isset($this->content['a_form']['hidden']['a' . $m[1] . '_dosave'])) {
				$target = array('postid' => (int) $m[1], 'form' => 'a_form', 'base' => 'pse_base_' . $m[1]);
			}
			if (!$target) {
				return;
			}

			$userid = (int) qa_get_logged_in_userid();
			$holder = qa_pse_acquire($target['postid'], $userid);
			$target['locked'] = $holder !== null && $holder['userid'] === $userid;

			if (!$target['locked'] && qa_get('pse_force') !== '1' && qa_post_text($target['base']) === null) {
				$target['waiting'] = true;
				$this->content[$target['form']] = $this->pse_wait_form($target, $holder);
			} else {
				// a form redisplayed after an error keeps the fingerprint it was opened with
				$base = qa_post_text($target['base']);
				$this->content[$target['form']]['hidden'][$target['base']] = $base !== null ? qa_html($base) : qa_pse_fingerprint($target['postid']);
			}
			$this->pse = $target;
		}

		private function pse_wait_form($target, $holder) {
			$params = $_GET;
			unset($params['qa'], $params['qa-rewrite']);
			// Q2A removes 'state' from $_GET once read, so rebuild it
			$params['state'] = 'edit-' . $target['postid'];
			$params['pse_force'] = '1';
			$back = $_GET;
			unset($back['qa'], $back['qa-rewrite'], $back['state'], $back['pse_force']);
			$html = '<div class="qa-pse-wait" style="padding:12px 14px;border:1px solid #d08b00;border-radius:6px;background:rgba(208,139,0,.07)">'
				. '<p style="margin:0 0 6px"><strong>' . strtr(qa_lang_html('qa_prevent_sim_edits_lang/editing_now'), array('^1' => qa_html(qa_pse_handle($holder['userid'])), '^2' => (int) $holder['age'])) . '</strong></p>'
				. '<p style="margin:0 0 10px">' . qa_lang_html('qa_prevent_sim_edits_lang/wait_auto') . ' <span id="qa-pse-status"></span></p>'
				. '<a class="qa-form-tall-button" href="' . qa_path_html(qa_request(), $params) . '">' . qa_lang_html('qa_prevent_sim_edits_lang/edit_anyway') . '</a> '
				. '<a href="' . qa_path_html(qa_request(), $back) . '">' . qa_lang_html('qa_prevent_sim_edits_lang/back') . '</a>'
				. '<p style="margin:8px 0 0;font-size:90%;opacity:.8">' . qa_lang_html('qa_prevent_sim_edits_lang/edit_anyway_note') . '</p></div>';
			$form = array(
				'style' => 'tall',
				'fields' => array('pse' => array('type' => 'custom', 'html' => $html)),
			);
			if ($target['form'] === 'a_form') {
				$form['id'] = $this->content['a_form']['id'];
			}
			return $form;
		}

		function body_script() {
			qa_html_theme_base::body_script();
			if (!$this->pse || (empty($this->pse['waiting']) && empty($this->pse['locked']))) {
				return;
			}
			$config = array(
				'url' => qa_path_absolute('edit-lock'),
				'code' => qa_get_form_security_code('edit-lock'),
				'postid' => $this->pse['postid'],
				'base' => $this->pse['base'],
				'waiting' => !empty($this->pse['waiting']),
				'heartbeat' => QA_PSE_HEARTBEAT * 1000,
			);
			$this->output('<script>(function(c){'
				. 'function send(action){var d=new FormData();d.append("action",action);d.append("postid",c.postid);d.append("code",c.code);'
				. 'return fetch(c.url,{method:"POST",body:d,credentials:"same-origin"}).then(function(r){return r.json();});}'
				. 'if(c.waiting){setInterval(function(){send("status").then(function(r){if(r.free){location.reload();}}).catch(function(){});},15000);return;}'
				// keep the lock while the editor is open
				. 'setInterval(function(){send("heartbeat").catch(function(){});},c.heartbeat);'
				// release on cancel or leaving the page; a save releases it on the server
				. 'var saving=false;document.addEventListener("submit",function(e){var f=e.target;if(!f||!f.elements||!f.elements[c.base])return;'
				. 'var s=e.submitter;saving=!(s&&s.name&&/docancel$/.test(s.name));},true);'
				. 'window.addEventListener("pagehide",function(){if(saving)return;var d=new FormData();d.append("action","release");d.append("postid",c.postid);d.append("code",c.code);'
				. 'if(navigator.sendBeacon){navigator.sendBeacon(c.url,d);}});'
				. '})(' . json_encode($config) . ');</script>');
		}

	} // end



/*
	Omit PHP closing tag to help avoid accidental output
*/
