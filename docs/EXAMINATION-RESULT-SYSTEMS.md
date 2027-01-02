# Examination result systems

Administrators choose GPA or Percentage when creating an examination. GPA is the default. The selection may be changed while the examination is open for setup and before marks are entered. The server and database reject later changes.

GPA presents subject grades, credit hours, grade points and GPA. Percentage presents full marks, pass marks, obtained marks, total marks and percentage. Both retain the existing exact calculation, pass criteria and merit ranking. Results, reports, teacher views and marksheets use the selected presentation.

The migration labels existing examinations Legacy and leaves sealed documents unchanged. Legacy documents retain their previous marks, grades and summary presentation. An eligible unmarked legacy examination can explicitly select a new format. New examinations cannot select Legacy. The migration refuses rollback once a new format has been selected.

No business tables are added. The inventory remains 15 business and 19 physical tables.
