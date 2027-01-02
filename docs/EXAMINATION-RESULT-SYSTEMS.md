# Examination result systems

Administrators choose GPA or Percentage when creating an examination. GPA is the default. The selection may be changed while the examination is open for setup and before marks are entered. The server and database reject later changes.

GPA presents subject grades, credit hours, grade points and GPA. Percentage presents full marks, pass marks, obtained marks, total marks and percentage. Both retain the existing exact calculation, pass criteria and merit ranking. Results, reports, teacher views and marksheets use the selected presentation.

The migration labels existing examinations Legacy and leaves sealed documents unchanged. Legacy documents retain their previous marks, grades and summary presentation. An eligible unmarked legacy examination can explicitly select a new format. New examinations cannot select Legacy. The migration refuses rollback once a new format has been selected.

No business tables are added. The inventory remains 15 business and 19 physical tables.

## Local schema verification

After updating application code, check migration status and the examinations table. If the result-system migration is pending, apply it with `php artisan migrate --path=database/migrations/2027_01_01_100000_add_examination_result_system.php`. Review other pending migrations separately.

The read-only ExaminationResultSystemSchemaTest can be enabled with NATIJA_VERIFY_LOCAL_SCHEMA=1 against the loopback MySQL natija database. Set DB_CONNECTION=mysql and DB_DATABASE=natija for the test process. It is skipped by default.
