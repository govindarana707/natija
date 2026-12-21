<?php

return [
    'school' => 'Padmakanya Secondary School',
    'year' => '2083',
    'activeExamination' => 'second-terminal',
    'statistics' => [
        ['label' => 'Students', 'value' => 512, 'icon' => 'people'],
        ['label' => 'Teachers', 'value' => 28, 'icon' => 'user'],
        ['label' => 'Subjects', 'value' => 18, 'icon' => 'book'],
        ['label' => 'Examinations', 'value' => 3, 'icon' => 'calendar-check'],
    ],
    'examinations' => [
        'final' => ['name' => 'Final Examination', 'class' => 'Class 10', 'type' => 'Final', 'completed' => 9, 'total' => 9, 'percentage' => 100, 'status' => 'published'],
        'second-terminal' => ['name' => 'Second Terminal', 'class' => 'Class 9', 'type' => 'Term', 'completed' => 7, 'total' => 9, 'percentage' => 78, 'status' => 'marks-pending'],
        'first-terminal' => ['name' => 'First Terminal', 'class' => 'Class 9', 'type' => 'Term', 'completed' => 9, 'total' => 9, 'percentage' => 100, 'status' => 'verification-pending'],
    ],
    'pendingWork' => [
        ['examination' => 'second-terminal', 'action' => 'marks', 'label' => 'Enter marks: Class 9 – Science'],
        ['examination' => 'first-terminal', 'action' => 'verification', 'label' => 'Verify results: First Terminal (Class 9)'],
    ],
    'activities' => [
        ['text' => 'Sita Shrestha entered marks for Class 9 – Mathematics.', 'time' => '2 hours ago'],
        ['text' => 'Administrator published results for Final Examination (Class 10).', 'time' => 'Yesterday'],
        ['text' => 'Ramesh Karki updated the Class 9 – Science marks draft.', 'time' => '2 days ago'],
    ],
];
