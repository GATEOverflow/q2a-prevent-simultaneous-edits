<?php

/*
	Question2Answer Plugin: Prevent Simultaneous Edits
	License: http://www.gnu.org/licenses/gpl.html
*/

	class qa_prevent_simultaneous_edits_module {

		// one lock row per post (InnoDB with a primary key, so taking a lock is atomic)
		function init_queries($tableslc) {
			$tablename = qa_db_add_table_prefix('edit_preventer');

			if (!in_array($tablename, $tableslc)) {
				return 'CREATE TABLE IF NOT EXISTS `'.$tablename.'` (
				  `postid` int(10) unsigned NOT NULL,
				  `accessed` datetime NOT NULL,
				  `userid` int(10) unsigned DEFAULT NULL,
				  PRIMARY KEY (`postid`)
				) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;';
			}

			$primary = qa_db_read_one_value(qa_db_query_sub("SHOW INDEX FROM `$tablename` WHERE Key_name='PRIMARY'"), true);
			if ($primary === null) {
				// old MyISAM table without a key: its rows are only stale locks
				return array(
					'DELETE FROM `'.$tablename.'`',
					'ALTER TABLE `'.$tablename.'` ENGINE=InnoDB, ADD PRIMARY KEY (`postid`)',
				);
			}
		}

	}


/*
	Omit PHP closing tag to help avoid accidental output
*/
