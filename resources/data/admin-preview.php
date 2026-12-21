<?php

return [
    'school' => 'Padmakanya Secondary School',
    'year' => '2083',
    'activeExamination' => 'final',
    'statistics' => [
        ['label' => 'Students', 'value' => 512],
        ['label' => 'Teachers', 'value' => 28],
        ['label' => 'Subjects', 'value' => 18],
        ['label' => 'Examinations', 'value' => 3],
    ],
    'examinations' => [
        'final' => ['name' => 'Final Examination', 'class' => 'Class 10', 'type' => 'Final', 'completed' => 7, 'total' => 9, 'percentage' => 78, 'status' => 'marks-pending'],
        'second-terminal' => ['name' => 'Second Terminal', 'class' => 'Class 9', 'type' => 'Term', 'completed' => 9, 'total' => 9, 'percentage' => 100, 'status' => 'verification-pending'],
        'first-terminal' => ['name' => 'First Terminal', 'class' => 'Class 9', 'type' => 'Term', 'completed' => 9, 'total' => 9, 'percentage' => 100, 'status' => 'published'],
    ],
    'pendingWork' => [
        ['examination' => 'final', 'action' => 'marks', 'label' => 'Enter marks: Class 10 – Science'],
        ['examination' => 'second-terminal', 'action' => 'verification', 'label' => 'Verify results: Second Terminal (Class 9)'],
    ],
    'activities' => [
        ['text' => 'Sita Shrestha entered Final Examination marks for Class 10 – Mathematics.', 'time' => '2 hours ago'],
        ['text' => 'Administrator processed Second Terminal results for Class 9. Verification pending.', 'time' => 'Yesterday'],
        ['text' => 'Ramesh Karki updated the Final Examination marks draft for Class 10 – Science.', 'time' => '2 days ago'],
    ],
];
