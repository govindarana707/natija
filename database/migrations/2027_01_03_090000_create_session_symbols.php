<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Run with examination writes paused. MySQL DDL commits implicitly.
        DB::statement(<<<'SQL'
            CREATE TABLE session_symbols (
                session_id BIGINT UNSIGNED NOT NULL,
                student_id BIGINT UNSIGNED NOT NULL,
                symbol VARCHAR(30) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
                PRIMARY KEY (session_id, student_id),
                UNIQUE KEY uq_session_symbol (symbol),
                FOREIGN KEY (session_id) REFERENCES academic_sessions(id),
                FOREIGN KEY (student_id) REFERENCES students(id),
                CHECK (REGEXP_LIKE(symbol, '^[A-Z0-9-]{1,30}$', 'c'))
            ) ENGINE=InnoDB
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER reserve_legacy_symbols BEFORE INSERT ON session_symbols FOR EACH ROW BEGIN
                IF EXISTS (
                    SELECT 1 FROM exam_participants p JOIN examinations e ON e.id = p.exam_id
                    WHERE p.symbol = NEW.symbol AND (p.student_id <> NEW.student_id OR e.session_id <> NEW.session_id)
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Historical symbol is reserved';
                END IF;
            END
            SQL);

        // Never rewrite snapshots. Reuse a sole reservation or the one published
        // value when every published document agrees with its own participant.
        DB::statement(<<<'SQL'
            INSERT INTO session_symbols (session_id, student_id, symbol)
            SELECT e.session_id, p.student_id,
                COALESCE(MAX(CASE WHEN c.result_state = 'Published' THEN p.symbol END), MIN(p.symbol)) AS symbol
            FROM exam_participants p
            JOIN examinations e ON e.id = p.exam_id
            JOIN exam_classes c ON c.id = p.exam_class_id
            LEFT JOIN student_results r ON r.participant_id = p.id
            WHERE p.symbol IS NOT NULL
            GROUP BY e.session_id, p.student_id
            HAVING COUNT(DISTINCT p.symbol) = 1 OR
                (COUNT(DISTINCT CASE WHEN c.result_state = 'Published' THEN p.symbol END) = 1
                AND SUM(CASE WHEN c.result_state = 'Published'
                    AND NOT (JSON_UNQUOTE(JSON_EXTRACT(r.document_snapshot, '$.identity.symbol')) <=> p.symbol)
                    THEN 1 ELSE 0 END) = 0)
            SQL);

        foreach (['INSERT', 'UPDATE'] as $event) {
            $condition = $event === 'INSERT' ? 'NEW.symbol IS NOT NULL' : 'OLD.symbol IS NULL AND NEW.symbol IS NOT NULL';
            DB::unprepared(<<<SQL
                CREATE TRIGGER require_session_symbol_{$event} AFTER {$event} ON exam_participants
                FOR EACH ROW BEGIN
                    IF {$condition} AND NOT EXISTS (
                        SELECT 1 FROM session_symbols s JOIN examinations e ON e.session_id = s.session_id
                        WHERE e.id = NEW.exam_id AND s.student_id = NEW.student_id AND s.symbol = NEW.symbol
                    ) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Participant requires matching session symbol';
                    END IF;
                END
                SQL);
        }

        foreach (['UPDATE', 'DELETE'] as $event) {
            DB::unprepared("CREATE TRIGGER protect_session_symbol_{$event} BEFORE {$event} ON session_symbols
                FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Session symbol assignments are immutable'");
        }

        DB::statement('ALTER TABLE exam_participants DROP INDEX uq_participant_symbol,
            ADD INDEX ix_participant_symbol (symbol)');
    }

    public function down(): void
    {
        if (DB::table('session_symbols')->exists() || DB::table('exam_participants')->whereNotNull('symbol')->exists()) {
            throw new RuntimeException('Symbol history requires a reviewed forward migration.');
        }

        DB::statement('ALTER TABLE exam_participants DROP INDEX ix_participant_symbol,
            ADD UNIQUE INDEX uq_participant_symbol (symbol)');
        foreach (['reserve_legacy_symbols', 'require_session_symbol_INSERT', 'require_session_symbol_UPDATE', 'protect_session_symbol_UPDATE', 'protect_session_symbol_DELETE'] as $trigger) {
            DB::unprepared("DROP TRIGGER {$trigger}");
        }
        DB::statement('DROP TABLE session_symbols');
    }
};
