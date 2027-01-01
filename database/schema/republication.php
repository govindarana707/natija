<?php

// Extend only the three frozen DS09 guards. All ordinary transitions retain their original checks.
return static function (string $name, string $sql): string {
    $replace = static function (string $old, string $new) use (&$sql): void {
        if (substr_count($sql, $old) !== 1) {
            throw new LogicException('Unexpected DS09 guard definition.');
        }
        $sql = str_replace($old, $new, $sql);
    };

    if ($name === 'trg_marks_transition') {
        $replace(' DECLARE tm', " DECLARE published_change BOOLEAN DEFAULT FALSE;\n DECLARE tm");
        $replace('e.status INTO tm,pm,phase_name', "e.status,c.result_state='Published' INTO tm,pm,phase_name,published_change");
        $replace('AND c.published_at IS NULL', "AND (c.published_at IS NULL OR c.result_state='Published')");
        $replace("phase_name NOT IN ('Marks Entry','Processing')", "(phase_name NOT IN ('Marks Entry','Processing') AND NOT (published_change AND phase_name='Completed'))");
        $replace(' IF event_actor IS NULL OR NOT (', <<<'SQL'
 IF published_change THEN
   IF NOT EXISTS (
     SELECT 1 FROM audit_events a JOIN exam_classes c ON c.id=OLD.exam_class_id
     WHERE a.id=NEW.audit_id AND a.action='marks.published_corrected' AND a.actor_id=event_actor
       AND a.actor_kind='Staff' AND event_role='Admin' AND phase_name IN ('Processing','Completed')
       AND NEW.audit_id<>OLD.audit_id AND NEW.reviewed_at>=OLD.reviewed_at
       AND JSON_EXTRACT(a.after_data,'$.last_editor_id')=event_actor AND JSON_EXTRACT(a.after_data,'$.reviewed_by')=event_actor
       AND BINARY JSON_UNQUOTE(JSON_EXTRACT(a.after_data,'$.review_reason'))=BINARY NEW.review_reason
       AND OLD.status='Verified' AND NEW.status='Verified' AND NEW.last_editor_id=event_actor
       AND NEW.reviewed_by=event_actor AND NEW.reviewed_at=a.occurred_at AND LENGTH(TRIM(a.reason))>0
       AND JSON_EXTRACT(a.before_data,'$.generation')=c.result_generation
       AND JSON_EXTRACT(a.before_data,'$.audit_id')=OLD.audit_id
       AND NOT (OLD.theory_mark<=>NEW.theory_mark AND OLD.practical_mark<=>NEW.practical_mark
                AND OLD.theory_absent=NEW.theory_absent AND OLD.practical_absent=NEW.practical_absent)
       AND JSON_CONTAINS(a.before_data,JSON_OBJECT('theory_mark',CAST(OLD.theory_mark AS CHAR),'practical_mark',CAST(OLD.practical_mark AS CHAR),
                 'theory_absent',OLD.theory_absent,'practical_absent',OLD.practical_absent))
       AND JSON_CONTAINS(a.after_data,JSON_OBJECT('theory_mark',CAST(NEW.theory_mark AS CHAR),'practical_mark',CAST(NEW.practical_mark AS CHAR),
                 'theory_absent',NEW.theory_absent,'practical_absent',NEW.practical_absent))
   ) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audited Admin correction required'; END IF;
 ELSEIF event_actor IS NULL OR NOT (
SQL);
        $replace("IF NEW.status<>'Draft' AND", "IF NOT published_change AND NEW.status<>'Draft' AND");
    }

    if ($name === 'trg_result_seal') {
        $replace("THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sealed academic output is immutable';", <<<'SQL'
THEN
   IF NOT EXISTS (
     SELECT 1 FROM exam_classes c JOIN marks m ON m.exam_class_id=c.id
     JOIN audit_events a ON a.id=m.audit_id JOIN users u ON u.id=a.actor_id
     JOIN audit_events proof ON proof.correlation_id=a.correlation_id AND proof.actor_id=a.actor_id
     WHERE c.id=OLD.exam_class_id AND c.result_state='Published' AND u.role='Admin' AND u.status='Active'
       AND OLD.id=NEW.id AND OLD.created_at=NEW.created_at AND OLD.exam_class_id=NEW.exam_class_id
       AND OLD.student_id=NEW.student_id AND OLD.participant_id=NEW.participant_id
       AND OLD.comparability_signature=NEW.comparability_signature AND OLD.applicable_max_total=NEW.applicable_max_total
       AND a.action='marks.published_corrected' AND a.entity_type='Mark' AND a.entity_id=m.id
       AND JSON_EXTRACT(a.before_data,'$.source_revision')=c.source_revision
       AND proof.actor_kind='Staff' AND BINARY proof.reason=BINARY a.reason
       AND proof.action='results.superseded' AND proof.entity_type='StudentResult' AND proof.entity_id=OLD.id
       AND JSON_EXTRACT(proof.before_data,'$.generation')=c.result_generation
       AND JSON_UNQUOTE(JSON_EXTRACT(proof.before_data,'$.digest'))=HEX(OLD.document_digest)
       AND JSON_UNQUOTE(JSON_EXTRACT(proof.after_data,'$.digest'))=HEX(NEW.document_digest)
       AND LENGTH(JSON_UNQUOTE(JSON_EXTRACT(proof.before_data,'$.sealed')))>0
       AND JSON_CONTAINS(NEW.document_snapshot,JSON_OBJECT('obtained_total',CAST(NEW.obtained_total AS CHAR),
          'percentage_display',CAST(NEW.percentage_display AS CHAR),'weighted_grade_sum',CAST(NEW.weighted_grade_sum AS CHAR),
          'gpa_display',CAST(NEW.gpa_display AS CHAR),'rank_number',NEW.rank_number,'result_status',NEW.result_status),'$.totals')
       AND NEW.credit_sum=OLD.credit_sum AND NEW.document_digest<>OLD.document_digest
   ) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sealed academic output is immutable'; END IF;
SQL);
    }

    if ($name === 'trg_class_workflow') {
        $replace('FOR EACH ROW BEGIN', <<<'SQL'
FOR EACH ROW workflow: BEGIN
 IF OLD.result_state='Published' AND NEW.result_state='Published' AND NEW.result_generation=OLD.result_generation+1 THEN
   IF NOT EXISTS (
     SELECT 1 FROM audit_events a JOIN marks m ON m.audit_id=a.id AND m.exam_class_id=OLD.id
     JOIN users u ON u.id=a.actor_id JOIN examinations e ON e.id=OLD.exam_id
     JOIN audit_events proof ON proof.correlation_id=a.correlation_id AND proof.actor_id=a.actor_id
     WHERE a.id=NEW.correction_event_id AND a.entity_id=m.id AND a.entity_type='Mark' AND a.action='marks.published_corrected'
       AND u.role='Admin' AND u.status='Active' AND e.status IN ('Processing','Completed')
       AND a.correlation_id=NEW.processing_request_key AND BINARY NEW.publication_reason=BINARY a.reason
       AND NEW.id=OLD.id AND NEW.exam_id=OLD.exam_id AND NEW.class_id=OLD.class_id AND NEW.session_id=OLD.session_id
       AND NEW.configuration_revision=OLD.configuration_revision AND NEW.roster_revision=OLD.roster_revision
       AND NEW.roster_confirmed_by=OLD.roster_confirmed_by AND NEW.roster_confirmed_at=OLD.roster_confirmed_at
       AND NEW.grading_version=OLD.grading_version AND NEW.template_version=OLD.template_version
       AND NEW.revision=OLD.revision+1 AND NEW.grant_epoch=OLD.grant_epoch+1 AND NEW.source_revision=OLD.source_revision+1
       AND NEW.published_by=u.id AND NEW.processed_by=u.id AND NEW.verified_by=u.id
       AND NEW.published_at=a.occurred_at AND NEW.processed_at=a.occurred_at AND NEW.verified_at=a.occurred_at
       AND NEW.backup_reference<>OLD.backup_reference AND NEW.input_digest<>OLD.input_digest
       AND proof.actor_kind='Staff' AND BINARY proof.reason=BINARY a.reason
       AND JSON_EXTRACT(proof.after_data,'$.backup_confirmed')=TRUE
       AND JSON_EXTRACT(proof.after_data,'$.correction_event_id')=a.id
       AND JSON_EXTRACT(proof.after_data,'$.result_generation')=NEW.result_generation
       AND JSON_EXTRACT(proof.after_data,'$.source_revision')=NEW.source_revision
       AND JSON_EXTRACT(proof.after_data,'$.grant_epoch')=NEW.grant_epoch
       AND proof.action='results.republished' AND proof.entity_type='ExamClass' AND proof.entity_id=OLD.id
       AND JSON_EXTRACT(proof.before_data,'$.result_generation')=OLD.result_generation
       AND JSON_UNQUOTE(JSON_EXTRACT(proof.before_data,'$.input_digest'))=HEX(OLD.input_digest)
       AND JSON_UNQUOTE(JSON_EXTRACT(proof.after_data,'$.input_digest'))=HEX(NEW.input_digest)
       AND JSON_UNQUOTE(JSON_EXTRACT(proof.after_data,'$.backup_reference'))=NEW.backup_reference
       AND NOT EXISTS (SELECT 1 FROM student_results s WHERE s.exam_class_id=OLD.id AND NOT EXISTS (
         SELECT 1 FROM audit_events doc WHERE doc.correlation_id=a.correlation_id AND doc.entity_id=s.id
         AND doc.entity_type='StudentResult' AND doc.action='results.superseded'
         AND JSON_UNQUOTE(JSON_EXTRACT(doc.after_data,'$.digest'))=HEX(s.document_digest)))
   ) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Complete audited republication required'; END IF;
   LEAVE workflow;
 END IF;
SQL);
    }

    return $sql;
};
