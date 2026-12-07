CREATE TABLE tx_lms3scormplayer_domain_model_scormpackage (
    name varchar(255) DEFAULT '' NOT NULL,
    zip_file int(11) unsigned DEFAULT '0' NOT NULL
);

CREATE TABLE tx_lms3scormplayer_domain_model_userscormpackage (
    user int(11) unsigned DEFAULT '0' NOT NULL,
    package int(11) unsigned DEFAULT '0' NOT NULL,
    lesson_locations text NOT NULL DEFAULT '',
    suspend_data text NOT NULL DEFAULT '',
    tstamp int(11) unsigned DEFAULT '0' NOT NULL,
    completed smallint(5) unsigned DEFAULT 0 NOT NULL,
    completed_at int(11) unsigned DEFAULT '0' NOT NULL,
    progress decimal(10,2) DEFAULT '0.00' NOT NULL,
    progress_decoder varchar(255) DEFAULT '' NOT NULL,
    completion_status varchar(20) DEFAULT '' NOT NULL,
    success_status varchar(20) DEFAULT '' NOT NULL,
    score_raw decimal(10,2) DEFAULT NULL,
    score_min decimal(10,2) DEFAULT NULL,
    score_max decimal(10,2) DEFAULT NULL,
    score_scaled decimal(6,4) DEFAULT NULL,
    time_spent int(11) unsigned DEFAULT '0' NOT NULL,
    visit_base int(11) unsigned DEFAULT '0' NOT NULL,
    visit_id varchar(32) DEFAULT '' NOT NULL,
    visit_save int(11) unsigned DEFAULT '0' NOT NULL,
    last_access int(11) unsigned DEFAULT '0' NOT NULL,

    UNIQUE KEY learner_package (user, package)
);
