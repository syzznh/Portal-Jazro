
<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function getAdminId(PDO $pdo): int {
    if (!empty($_SESSION['admin_id'])) {
        return (int)$_SESSION['admin_id'];
    }

    $id = $pdo->query("SELECT admin_id FROM admin ORDER BY admin_id ASC LIMIT 1")->fetchColumn();

    if (!$id) {
        throw new RuntimeException('Admin record not found.');
    }

    return (int)$id;
}

$message = '';
$messageType = 'success';
$activeTab = $_GET['tab'] ?? 'reports';

// Curriculum hierarchy is read from Learning Materials so new curriculum entries
// appear automatically without hardcoding Stage / Level / Module choices.
$curriculumOptions = [];
try {
    $curriculumRows = $pdo->query(
        "SELECT stage_name, stage_level, curriculum_module, material_title
         FROM learning_material
         WHERE stage_name IS NOT NULL AND stage_name <> ''
           AND stage_name <> 'Online'
           AND stage_level IS NOT NULL AND stage_level <> ''
           AND curriculum_module IS NOT NULL AND curriculum_module <> ''
         ORDER BY material_id ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($curriculumRows as $row) {
        $stage = trim((string)$row['stage_name']);
        $stageLevel = trim((string)$row['stage_level']);
        $module = trim((string)$row['curriculum_module']);
        $title = trim((string)$row['material_title']);
        if ($stage === '' || $stageLevel === '' || $module === '') continue;

        // Group MBOT 1 lesson files under the actual programme/sub-module.
        $subModule = $title;
        if (preg_match('/Mbot\s+Junior\s+Level/i', $title)) {
            $subModule = 'Junior Level';
        } elseif (preg_match('/Mbot\s+Intermediate\s+1/i', $title)) {
            $subModule = 'Intermediate 1 Level';
        } elseif (preg_match('/Mbot\s+Intermediate\s+2/i', $title)) {
            $subModule = 'Intermediate 2 Level';
        } elseif (preg_match('/Mbot\s+Advance/i', $title)) {
            $subModule = 'Advance Level';
        } elseif (preg_match('/Mbot\s+2\s*\(Junior/i', $title)) {
            $subModule = 'Junior Level';
        } elseif (preg_match('/Mbot\s+2\s*\(Intermediate/i', $title)) {
            $subModule = 'Intermediate Level';
        } elseif (preg_match('/Mbot\s+2\s*\(Advance/i', $title)) {
            $subModule = 'Advance Level';
        } else {
            $subModule = preg_replace('/\s*-\s*C\d{1,2}\s+Notes$/i', '', $title);
            $subModule = preg_replace('/\s+Revision$/i', '', $subModule);
        }

        // Normalize curriculum labels from Learning Materials so equivalent
        // values (for example ADVANCE and Advance Level) appear only once.
        $normalizedSubModule = strtoupper(trim(preg_replace('/\s+/', ' ', $subModule)));
        $subModuleAliases = [
            'ADVANCE' => 'Advance Level',
            'ADVANCED' => 'Advance Level',
            'ADVANCE LEVEL' => 'Advance Level',
            'JUNIOR' => 'Junior Level',
            'JUNIOR LEVEL' => 'Junior Level',
            'INTERMEDIATE 1' => 'Intermediate 1 Level',
            'INTERMEDIATE 1 LEVEL' => 'Intermediate 1 Level',
            'IM1' => 'Intermediate 1 Level',
            'INTERMEDIATE 2' => 'Intermediate 2 Level',
            'INTERMEDIATE 2 LEVEL' => 'Intermediate 2 Level',
            'IM2' => 'Intermediate 2 Level'
        ];
        if (isset($subModuleAliases[$normalizedSubModule])) {
            $subModule = $subModuleAliases[$normalizedSubModule];
        }

        $key = $stage . '|' . $stageLevel . '|' . $module . '|' . $subModule;
        $curriculumOptions[$key] = [
            'stage' => $stage,
            'stage_level' => $stageLevel,
            'module' => $module,
            'submodule' => $subModule
        ];
    }
    $curriculumOptions = array_values($curriculumOptions);
    // Online Class levels are selected directly; class group is detected from the chosen JTC class.
    foreach (range(1, 5) as $onlineLevel) {
        $curriculumOptions[] = ['stage' => 'Online', 'stage_level' => 'Level ' . $onlineLevel, 'module' => '', 'submodule' => ''];
    }
} catch (Throwable $e) {
    $curriculumOptions = [];
}

/* AJAX: load report-card information from the selected student's class records. */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'fetch_report_data') {
    header('Content-Type: application/json; charset=utf-8');
    try {
        $studentId = (int)($_POST['student_id'] ?? 0);
        $classId = (int)($_POST['class_id'] ?? 0);
        $year = (int)($_POST['academic_year'] ?? date('Y'));
        $selectedLevel = trim((string)($_POST['level'] ?? ''));
        $selectedModule = trim((string)($_POST['module'] ?? ''));
        $postedStage = trim((string)($_POST['stage'] ?? ''));
        $postedStageLevel = trim((string)($_POST['stage_level'] ?? ''));
        $selectedStage = trim((string)($_POST['stage'] ?? ''));
        $selectedStageLevel = trim((string)($_POST['stage_level'] ?? ''));
        if ($studentId < 1 || $classId < 1 || $year < 2000 || $year > 2100 || $selectedLevel === '') {
            throw new RuntimeException('Please select a student, class, level and valid academic year.');
        }

        // Online Class uses the selected JTC class group (G14/G15/G16), not a separate Group dropdown.
        if (strcasecmp($postedStage, 'Online') === 0) {
            $classStmt = $pdo->prepare('SELECT class_code, class_name FROM classes WHERE class_id = ? LIMIT 1');
            $classStmt->execute([$classId]);
            $classInfo = $classStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $classIdentity = strtoupper((string)($classInfo['class_code'] ?? '') . ' ' . (string)($classInfo['class_name'] ?? ''));
            $group = '';
            if (preg_match('/\bG\s*14\b/', $classIdentity)) $group = 'G14';
            elseif (preg_match('/\bG\s*15\b/', $classIdentity)) $group = 'G15';
            elseif (preg_match('/\bG\s*16\b/', $classIdentity)) $group = 'G16';
            if ($group === '') throw new RuntimeException('The selected class is not a recognised JTC Online group (G14/G15/G16).');
            $onlineLevelNumber = 0;
            if (preg_match('/LEVEL\s*([1-5])/i', $postedStageLevel, $lm)) $onlineLevelNumber = (int)$lm[1];
            if (!$onlineLevelNumber) throw new RuntimeException('Please select an Online Class level.');
            $onlineTopics = [
                '1|G15' => [
                    'Student understands what programming is and knows how to code a program.',
                    'Student is exposed to concepts of pseudocode and flowchart and able to identify shapes used in the flowchart.',
                    'Student is able to understand the fundamentals of programming and implement an algorithm to solve the background process (pseudocode, flowchart).',
                    'Student is able to draw a flowchart based on given tasks in Hour of Code (HOC).',
                    'Student is able to identify situations where sequence and decision are required in a programming.',
                    'Student is able to identify situations where decision or loop is required in a programming.',
                    'Student is able to use VEX interface to code and understand components in VEX layouts.',
                    'Student is able to solve Number Maze using Sequence programming.',
                    'Student is able to solve Number Maze using Loop programming.',
                    'Student is able to complete Coral Reef module based on prior knowledge.',
                    'Student is able to complete coding exercise in Hour of Code',
                    'Student is able to complete coding exercise in VEX VR'
                ],
                '2|G15' => [
                    'Student understands to navigate a maze using bumper sensor',
                    'Student will be able to identify the mblok5 layouts and can make the characters move a simple movement.',
                    'Student is able to understand the fundamentals of programming and implement an algorithm to solve the background process (pseudocode,',
                    'Student will be able to add character into the game',
                    'Student is able to identify decisions with colors using color sensors',
                    'Student will improve the maze with adding the traps',
                    'Student is able to use VEX interface to code ultrasonic sensor and color sensor',
                    'Student is able to solve Number Maze using Sequence programming.',
                    'Student is able to make a cheat code in maze game.',
                    'Student is able to complete robotics application using coding for robotic vacuum',
                    'Student will be able to collect the disk based on different colors',
                    'Student will be able to add and coding sprite into the game'
                ],
                '3|G14' => [
                    'Student is able to identify Tinkercad.com layout and register themselves on the website.',
                    'Student is able to identify the Makecode.com layout and function of each block.',
                    'Student is able to exercise 3D Modeling skills to create simple innovation.',
                    'Student is able to code the Microbit using touch button, music and logical.',
                    'Student is able to exercise 3D Modeling skills to create solar house.',
                    'Student is able to apply daily equipment and create thermometer using Microbit.',
                    'Student is able to exercise 3D Modeling skills to create his/her first 3D animated character.',
                    'Student is able to understand and code the Microbit to create simple project and interpret flowchart into coding.',
                    'Student is able to use creative thinking to create home-used innovation product.',
                    'Student is able to understand and code the Microbit to create simple project and interpret flowchart into coding.',
                    '3D designing exercise',
                    'Microbit coding exercise'
                ],
                '3|G15' => [
                    'Introduction to Tinkercad and Basic 3D Modelling',
                    'Introduction to Micro:bit Components and Functions',
                    '3D Keychain Design',
                    'Micro:bit Block Coding with Touch, Music and Logic',
                    '3D Solar-Powered House Design',
                    'Temperature Sensor Programming and Measurement',
                    '3D Object Animation',
                    'Situational Problem-Solving Using Coding and Flowcharts',
                    'Mini Competition: 3D Stationery Case Design',
                    'Micro:bit Calculator Programming',
                    '3D Chest Box Design',
                    'Detailed 3D Micro-Coin Design'
                ]
            ];
            $topics = $onlineTopics[$onlineLevelNumber . '|' . $group] ?? [];
            $attendanceStmt = $pdo->prepare("SELECT SUM(CASE WHEN a.attendance_status='Present' THEN 1 ELSE 0 END) present_count, SUM(CASE WHEN a.attendance_status='Absent' THEN 1 ELSE 0 END) absent_count FROM attendance a INNER JOIN class_session cs ON cs.session_id=a.session_id WHERE a.student_id=? AND cs.class_id=? AND YEAR(cs.session_date)=? AND cs.status='Completed' AND a.attendance_status IN ('Present','Absent')");
            $attendanceStmt->execute([$studentId, $classId, $year]);
            $ar = $attendanceStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $present = (int)($ar['present_count'] ?? 0); $absent = (int)($ar['absent_count'] ?? 0); $total = $present + $absent;
            echo json_encode(['success'=>true,'attendance'=>$total ? round(($present/$total)*100,2) : 0,'present_count'=>$present,'absent_count'=>$absent,'topics'=>$topics,'message'=>$topics ? count($topics).' Online '.$postedStageLevel.' topics loaded for '.$group.'.' : 'No official topics are available yet for '.$postedStageLevel.' '.$group.'. Level 4 and Level 5 are not configured yet.']);
            exit;
        }

        // Only count recorded Present/Absent statuses. Hold is excluded from the percentage.
        $attendanceStmt = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN a.attendance_status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                SUM(CASE WHEN a.attendance_status = 'Absent' THEN 1 ELSE 0 END) AS absent_count
             FROM attendance a
             INNER JOIN class_session cs ON cs.session_id = a.session_id
             WHERE a.student_id = ? AND cs.class_id = ?
               AND YEAR(cs.session_date) = ?
               AND cs.status = 'Completed'
               AND a.attendance_status IN ('Present', 'Absent')"
        );
        $attendanceStmt->execute([$studentId, $classId, $year]);
        $attendanceRow = $attendanceStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $present = (int)($attendanceRow['present_count'] ?? 0);
        $absent = (int)($attendanceRow['absent_count'] ?? 0);
        $total = $present + $absent;
        $attendancePercentage = $total > 0 ? round(($present / $total) * 100, 2) : 0;

        // Use the selected class's session topics to identify its programme and level.
        // Then show only modules in that programme/level for assessments the student submitted.
        $sessionTopicStmt = $pdo->prepare(
            "SELECT topic, group_topic
             FROM class_session
             WHERE class_id = ? AND YEAR(session_date) = ?
               AND status <> 'Cancelled'
             ORDER BY session_date ASC, session_id ASC"
        );
        $sessionTopicStmt->execute([$classId, $year]);
        $sessionTopicRows = $sessionTopicStmt->fetchAll(PDO::FETCH_ASSOC);

        $classCategories = [];
        $classLevels = [];
        $categoryAliases = [
            'JTC' => ['JTC'],
            'Jazrobot' => ['JAZROBOT', 'JAZ ROBOT'],
            'Junior' => ['JUNIOR'],
            'IM1' => ['IM1', 'INTERMEDIATE 1'],
            'IM2' => ['IM2', 'INTERMEDIATE 2'],
            'Advance' => ['ADVANCE', 'ADVANCED'],
            'Drone' => ['DRONE', 'DRONE SIMULATION', 'DRONE CODING']
        ];
        foreach ($sessionTopicRows as $sessionTopicRow) {
            $sessionText = strtoupper(trim((string)($sessionTopicRow['topic'] ?? '') . ' ' . (string)($sessionTopicRow['group_topic'] ?? '')));
            if ($sessionText === '') continue;
            foreach ($categoryAliases as $category => $aliases) {
                foreach ($aliases as $alias) {
                    if (preg_match('/(?<![A-Z0-9])' . preg_quote($alias, '/') . '(?![A-Z0-9])/', $sessionText)) {
                        $classCategories[$category] = true;
                        break;
                    }
                }
            }
            if (preg_match_all('/\b(?:LEVEL|L)\s*([0-9]+)\b/i', $sessionText, $levelMatches)) {
                foreach ($levelMatches[1] as $classLevel) $classLevels[(string)(int)$classLevel] = true;
            }
        }

        // Match the admin-selected level before loading topics, so sessions from
        // IM1, IM2, Junior, Advance, etc. are never mixed together.
        $levelText = strtoupper($selectedLevel);
        $levelAliases = [
            'IM1' => ['IM1', 'INTERMEDIATE 1'],
            'IM2' => ['IM2', 'INTERMEDIATE 2'],
            'JUNIOR' => ['JUNIOR', 'JR'],
            'ADVANCE' => ['ADVANCE', 'ADVANCED'],
            'JAZROBOT' => ['JAZROBOT', 'JAZ ROBOT'],
            'JTC' => ['JTC'],
            'DRONE' => ['DRONE', 'DRONE SIMULATION', 'DRONE CODING'],
            'AI' => ['ARTIFICIAL INTELLIGENCE', 'INTRO TO AI', 'AI'] ,
            'IOT' => ['INTRO TO IOT', 'IOT', 'INTERNET OF THINGS'],
            'SPACE' => ['SPACE DISCOVERER', 'SPACE ROBOTICS', 'SPACE']
        ];
        $selectedCategory = '';
        foreach ($levelAliases as $category => $aliases) {
            foreach ($aliases as $alias) {
                if (preg_match('/(?<![A-Z0-9])' . preg_quote($alias, '/') . '(?![A-Z0-9])/', $levelText)) {
                    $selectedCategory = $category;
                    break 2;
                }
            }
        }
        if ($selectedCategory === '' && preg_match('/DRONE/i', $selectedLevel)) $selectedCategory = 'DRONE';
        if ($selectedCategory === '' && preg_match('/JAZ\s*ROBOT/i', $selectedLevel)) $selectedCategory = 'JAZROBOT';
        // Stage 1 Level 3 is ONE combined report card covering Drone, Space, AI and IoT.
        if (preg_match('/STAGE\s*1\s*LEVEL\s*3/i', $selectedLevel)) {
            $selectedCategory = 'STAGE1L3';
        }
        // Stage 2 Level 1 uses the same 12 official topics for all five modules.
        $isStage2Level1 = (
            preg_match('/^Stage\\s*2$/i', $postedStage) &&
            preg_match('/^Level\\s*1$/i', $postedStageLevel)
        ) || (
            preg_match('/STAGE\\s*2/i', $selectedLevel) &&
            preg_match('/LEVEL\\s*1/i', $selectedLevel)
        );
        if ($isStage2Level1) {
            $selectedCategory = 'STAGE2L1_SHARED';
        }
        // Stage 2 Level 3 is one combined report card covering Space Explorer, 3D Design, AI and IoT (4 classes each; 16 classes total).
        $isStage2Level3 = (
            preg_match('/^Stage\s*2$/i', $postedStage) &&
            preg_match('/^Level\s*3$/i', $postedStageLevel)
        ) || (
            preg_match('/STAGE\s*2/i', $selectedLevel) &&
            preg_match('/LEVEL\s*3/i', $selectedLevel)
        );
        if ($isStage2Level3) {
            $selectedCategory = 'STAGE2L3_SPACE_ROBOTICS';
        }
        // Stage 2 Level 2 / Drone Coding has three separate report-card programmes.
        if (preg_match('/DRONE PILOT CLASS/i', $selectedLevel)) $selectedCategory = 'S2L2_DRONE_PILOT';
        elseif (preg_match('/DRONE SURVEYOR CLASS/i', $selectedLevel)) $selectedCategory = 'S2L2_DRONE_SURVEYOR';
        elseif (preg_match('/DRONE CARGO CLASS/i', $selectedLevel)) $selectedCategory = 'S2L2_DRONE_CARGO';


        // Official MBOT Intermediate 1 topic titles, taken from the supplied JAZRO report card.
        // class_session.topic stores curriculum codes (for example, "MBOT IM1 C01"),
        // so translate those codes into the full titles used on the report card.
        // Full lesson titles transcribed from the JAZRO report-card samples
        // supplied for each programme. Keep the keys aligned with C01, C02, etc.
        // Add further programme maps here when their official report-card samples
        // or lesson PDFs are supplied; do not guess missing lesson names.
        $curriculumTopicTitles = [
            'STAGE2L1_SHARED' => [
                '01' => 'LED Control and Buzzer Activation',
                '02' => 'Learn circuit basics, simulate in Tinkercad, and explore Arduino Uno',
                '03' => 'Apply flowcharts and Tinkercad to build circuits with digital and analog inputs.',
                '04' => 'Learn circuit basics, simulate in Tinkercad, and program LED',
                '05' => 'Explore Microbit basics, code navigation, and create projects',
                '06' => 'Utilize advanced Microbit features and coding techniques',
                '07' => 'Explore sound wave conversion, tone programming, and interactive music',
                '08' => 'Learn Microbit basics, servo integration, and use conditional logic',
                '09' => 'Discover coding basics through simple analogies and learn game-building',
                '10' => 'Learn coding fundamentals while programming a robot for navigation.',
                '11' => 'Explore coding fundamentals through analogies and learn detect colors',
                '12' => 'Discover robotics basics, program robots for challenges'
            ],
            'STAGE2L3_SPACE_ROBOTICS' => [
                '01' => 'Mechanical Design in Robotics',
                '02' => 'Energy Concepts in Space Robotics',
                '03' => 'Integrating Temperature Sensors in Space Robotics',
                '04' => 'The Role of Robots in Space Exploration',
                '05' => 'Getting Started with CodeBlocks: Basics of Shape Manipulation',
                '06' => 'Creating Gears with CodeBlocks: Advanced Shape Manipulation',
                '07' => 'Arduino Prototyping Essentials',
                '08' => '3D Printing Your Prototype',
                '09' => 'AI in Everyday Life: Understanding and Exploring Artificial Intelligence',
                '10' => 'AI Recognition',
                '11' => 'Introduction to AI Images: Tools and Concepts',
                '12' => 'Mastering AI Image Generation: Ethics, Creativity, and Projects',
                '13' => 'Connecting Blynk with Microcontrollers: ESP8266 Basics',
                '14' => 'Reading Sensor Data and Sending to Blynk App',
                '15' => 'Automating LEDs with Blynk App: Timers and Conditions',
                '16' => 'Automated Light Control: IoT with LDR and Blynk'
            ],
                        'S2L2_DRONE_PILOT' => [
                '01' => 'First Drone Flight using Mobile Applications.',
                '02' => 'Basic Drone Navigation from Point A to Point B (Part 1).',
                '03' => 'Practising Drone Navigation and Direction Control (Part 2).',
                '04' => 'Drone Stabilisation through Press-and-Release Movement.',
                '05' => 'Drone Troubleshooting: Understanding and Replacing Propellers.',
                '06' => 'Revision and Hands-on Drone Flying Activities.',
                '07' => 'Advanced Point-to-Point Drone Navigation (Part 3).',
                '08' => 'Drone Safety Rules and Flying Precautions.',
                '09' => 'Aerial Photography using a Drone Camera.',
                '10' => 'Improving Point-to-Point Flight Skills (Part 4).',
                '11' => 'Basic Aviation Concepts and Technical Terminology.',
                '12' => 'Remote Control Junior Challenge I: Applying Drone Flying Skills.'
            ],
            'S2L2_DRONE_SURVEYOR' => [
                '01' => 'Introduction to Micro:bit and its basic functions.',
                '02' => 'Micro:bit Programming Fundamentals (Part 1).',
                '03' => 'Micro:bit Programming and Basic Coding (Part 2).',
                '04' => 'Micro:bit Programming and Interactive Functions (Part 3).',
                '05' => 'Controlling Drones using Micro:bit (Part 1).',
                '06' => 'Drone Control Programming using Micro:bit (Part 2).',
                '07' => 'Single-Hand Micro:bit Drone Control.',
                '08' => 'Two-Hand Micro:bit Drone Control.',
                '09' => 'Revision and Hands-on Programming Activities.',
                '10' => 'Creating Tables and Entering Data in Spreadsheets (Part 1).',
                '11' => 'Organising Spreadsheet Data and Values (Part 2).',
                '12' => 'Integrating Spreadsheets with Drone Operations.',
                '13' => 'Collecting Micro:bit Data and Recording it in Spreadsheets.',
                '14' => 'Controlling Drones using Spreadsheet Values (Part 1).',
                '15' => 'Advanced Spreadsheet-Based Drone Control (Part 2).',
                '16' => 'Intermediate Drone Racing Challenge.'
            ],
            'S2L2_DRONE_CARGO' => [
                '01' => 'Understanding Coordinates for drone navigation.',
                '02' => 'Introduction to 3D Design using Tinkercad.',
                '03' => 'Creating a First 3D Design using Tinkercad.',
                '04' => 'Designing a Custom Drone Hook using 3D Modelling.',
                '05' => 'Introduction to Drone Cargo Systems and Applications.',
                '06' => 'Revision and Hands-on Design Activities.',
                '07' => 'Understanding Communication for Drone Traffic Control.',
                '08' => 'Introduction to 3D Printing and its Applications.',
                '09' => '3D Printing Drone Hooks and Setting Up Payload Cargo.',
                '10' => 'Testing Drone Cargo Delivery and Payload Handling.',
                '11' => 'Calculating Drone Performance and Delivery Efficiency.',
                '12' => 'Advanced Drone Racing Challenge.'
            ],
            'IM1' => [
                '01' => 'Introduction to Robotic Sensor',
                '02' => 'How Robots See the World Using Ultrasonic Sensor',
                '03' => 'Importance of Gears and Motors',
                '04' => 'Light Sensing Robots',
                '05' => 'LED Display Outputs',
                '06' => 'Recap Class I (Chapters 1-5)',
                '07' => 'Coding Class Challenge',
                '08' => 'Mechanical design (Robot Design)',
                '09' => 'Servo motor design',
                '10' => 'Automating Robots to Follow a Line',
                '11' => 'Recap Class II (chapter 7-10)',
                '12' => 'Design Your Own Robot #2 (Slass Assessment)'
            ],
            'JUNIOR' => [
                '01' => 'Sequence Function: Give basic movement instructions to robot.',
                '02' => 'Speed Function: Change speed movement and learn flowchart.',
                '03' => 'Loop Function: Repeating instructions to robot.',
                '04' => 'Stop Function: Learn how to terminate instructions to robot.',
                '05' => 'Wait Function: Basic robotic sensor instructions.',
                '06' => 'Recap and Activity Class',
                '07' => 'Branch Function: Enable robot to make decision based on input.',
                '08' => 'Condition Function: Introduction to If and else function.',
                '09' => 'Compare Function: Program robot to move based on comparison function.',
                '10' => 'Lightness Function: Introduction to light sensor.',
                '11' => 'Numbers Function: Introduction to variables in programming.',
                '12' => 'Class challenge'
            ],
            'IM2' => [
                '01' => 'Introduction to MBlock 5 + Intro to sensor (Recap IM1 Class)',
                '02' => 'Ultrasonic + LED',
                '03' => 'RGB Line Sensor',
                '04' => 'Object obstacle + RGB Line Sensor',
                '05' => 'onboard button',
                '06' => 'Recap Class',
                '07' => 'Color Sensor',
                '08' => 'Color Sensor + LED',
                '09' => 'Bluetooth Controller I',
                '10' => 'Bluetooth Controller II (LED, Buzzer, Movement, Servo Motor)',
                '11' => 'Servo motor & Gripper',
                '12' => 'Class Assessment'
            ],
            'ADVANCE' => [
                '01' => 'Programming in C++ Exercise',
                '02' => 'Basic Movement using Coding',
                '03' => 'Movement using Sensor Coding (Ultrasonic)',
                '04' => 'Mini Challenge',
                '05' => 'Project coding for Buzzer',
                '06' => 'Project coding for Line Follower',
                '07' => 'Project coding for Color Sensor',
                '08' => 'Project coding for Line Follower + LED Matrix'
            ],
            'JAZROBOT' => [
                '01' => 'Installation Jazrobot S1',
                '02' => 'Movement & Speed',
                '03' => 'Rgb Led + Movement',
                '04' => 'Buzzer + Rgb Led + Movement',
                '05' => 'Ultrasonic Sensor',
                '06' => 'Line Follower 2 Sensor',
                '07' => 'Push Button',
                '08' => 'Servo + Gripper',
                '09' => 'Oled',
                '10' => 'Ldr Sensor',
                '11' => 'Line Follower 5 Sensor',
                '12' => 'Bluetooth Controller',
                '13' => 'Iot + Led +Movement'
            ],
            'DRONE' => [
                '01' => 'Introduction To Microbit',
                '02' => 'Using Microbit For Programming 101 (Part 1)',
                '03' => 'Using Microbit For Programming 101 (Part 2)',
                '04' => 'Using Microbit For Programming 101 (Part 3)',
                '05' => 'Using Microbit To Control Drone Part 1',
                '06' => 'Using Microbit To Control Drone Part 2',
                '07' => 'Using Microbit (1 Hands) To Control Drone',
                '08' => 'Using Microbit (2 Hands) To Control Drone',
                '09' => 'Recap+Activity',
                '10' => 'Create Table And Values In Spreadsheet Part 1',
                '11' => 'Create Table And Values In Spreadsheet Part 2',
                '12' => 'Using Spreadsheets With Drone',
                '13' => 'Collecting Data From Microbit And Recording Them Into Spreadsheet',
                '14' => 'Controlling Drone With Spreadsheets Values Part 1',
                '15' => 'Controlling Drone With Spreadsheets Values Part 2',
                '16' => 'Drone Racing Intermediate'
            ],
            'AI' => [
                '01' => 'Introduction to Space Robotics: Concepts and Famous Robots',
                '02' => 'Introduction to Space Robotics: Gravity and Motion in Space',
                '03' => 'Introduction to Artificial Intelligence: Concepts, Creativity, and Ethics',
                '04' => 'Introduction to ChatGPT: Understanding AI and Its Applications',
                '05' => 'Introduction to Internet of Things: Understanding IoT and Its Components',
                '06' => 'Introduction to Internet of Things: Exploring Advanced IoT Components'
            ],
            'STAGE1L3' => [
                '01' => 'Introduction to Space Robotics: Concepts and Famous Robots',
                '02' => 'Introduction to Space Robotics: Gravity and Motion in Space',
                '03' => 'Introduction to Artificial Intelligence: Concepts, Creativity, and Ethics',
                '04' => 'Introduction to ChatGPT: Understanding AI and Its Applications',
                '05' => 'Introduction to Internet of Things: Understanding IoT and Its Components',
                '06' => 'Introduction to Internet of Things: Exploring Advanced IoT Components'
            ]
        ];

        // Stage 1 Level 3 has ONE report card with exactly the six official
        // Space, AI and IoT topics shown in the supplied S1L3 report-card sample.
        // The separate 16-topic Microbit/Drone list belongs to the Drone RC,
        // so it must not be included in the Stage 1 Level 3 report card.
        // S1L3 is a single combined report card. Always use these six official
        // topics; do not append the separate 16-topic Drone curriculum.

        // Collect topics with a curriculum sequence number so the report card
        // follows C01, C02 ... C12, with revision topics placed after regular classes.
        $topicEntries = [];
        foreach ($sessionTopicRows as $sessionTopicRow) {
            $rawTopicName = trim((string)($sessionTopicRow['topic'] ?? ''));
            if ($rawTopicName === '') continue;
            $sessionText = strtoupper($rawTopicName . ' ' . (string)($sessionTopicRow['group_topic'] ?? ''));
            $matchesLevel = false;
            if ($selectedCategory === 'STAGE1L3') {
                $stage1Level3Aliases = [
                    'DRONE', 'DRONE SIMULATION', 'DRONE CODING',
                    'SPACE', 'SPACE DISCOVERER', 'SPACE ROBOTICS',
                    'AI', 'INTRO TO AI', 'ARTIFICIAL INTELLIGENCE',
                    'IOT', 'INTRO TO IOT', 'INTERNET OF THINGS'
                ];
                foreach ($stage1Level3Aliases as $alias) {
                    if (preg_match('/(?<![A-Z0-9])' . preg_quote($alias, '/') . '(?![A-Z0-9])/', $sessionText)) {
                        $matchesLevel = true;
                        break;
                    }
                }
            } elseif (in_array($selectedCategory, ['S2L2_DRONE_PILOT','S2L2_DRONE_SURVEYOR','S2L2_DRONE_CARGO'], true)) {
                $matchesLevel = true;
            } elseif ($selectedCategory !== '') {
                foreach ($levelAliases[$selectedCategory] as $alias) {
                    if (preg_match('/(?<![A-Z0-9])' . preg_quote($alias, '/') . '(?![A-Z0-9])/', $sessionText)) {
                        $matchesLevel = true;
                        break;
                    }
                }
            } else {
                $matchesLevel = strpos($sessionText, $levelText) !== false;
            }
            if (!$matchesLevel) continue;

            $topicName = $rawTopicName;
            $sequence = 900;
            if (preg_match('/\bC(\d{1,2})\b/i', $rawTopicName, $codeMatch)) {
                $sequence = (int)$codeMatch[1];
                if (isset($curriculumTopicTitles[$selectedCategory])) {
                    $code = str_pad($codeMatch[1], 2, '0', STR_PAD_LEFT);
                    if (isset($curriculumTopicTitles[$selectedCategory][$code])) {
                        $topicName = $curriculumTopicTitles[$selectedCategory][$code];
                    }
                }
            } elseif (preg_match('/\bREV(?:ISION)?\b/i', $rawTopicName)) {
                $sequence = 1000;
            }

            // Deduplicate by displayed title while keeping the earliest curriculum position.
            if (!isset($topicEntries[$topicName]) || $sequence < $topicEntries[$topicName]['sequence']) {
                $topicEntries[$topicName] = ['name' => $topicName, 'sequence' => $sequence];
            }
        }
        // When an official topic list exists for the selected sub-module,
        // load the complete curriculum list directly. Do not require matching
        // class_session rows just to display the syllabus topics in the form.
        // Session rows remain useful for attendance and for programmes without
        // an official topic map yet.
        if ($selectedCategory !== '' && !empty($curriculumTopicTitles[$selectedCategory])) {
            $topicEntries = [];
            foreach ($curriculumTopicTitles[$selectedCategory] as $code => $officialTitle) {
                $topicEntries[] = [
                    'name' => $officialTitle,
                    'sequence' => (int)$code
                ];
            }
        }

        $topicEntries = array_values($topicEntries);
        usort($topicEntries, static function ($a, $b) {
            return ($a['sequence'] <=> $b['sequence']) ?: strcasecmp($a['name'], $b['name']);
        });
        $topics = array_column($topicEntries, 'name');

        echo json_encode([
            'success' => true,
            'attendance' => $attendancePercentage,
            'present_count' => $present,
            'absent_count' => $absent,
            'topics' => $topics,
            'message' => count($topics) > 0 ? (($selectedCategory === 'STAGE1L3') ? 'Six Stage 1 Level 3 topics (Space, AI and IoT) loaded.' : 'Topics loaded from the selected class sessions. Please review and rate each topic.') : 'No class topics found for this class and academic year. You can add topics manually.'
        ]);
    } catch (Throwable $e) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

if (!in_array($activeTab, ['certificates', 'reports'], true)) {
    $activeTab = 'certificates';
}

/* =========================================
   HANDLE FORM SUBMISSIONS
========================================= */

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $action = $_POST['action'] ?? '';

        /* SAVE CERTIFICATE */
        if ($action === 'save_certificate') {

            $id = (int)($_POST['certificate_id'] ?? 0);
            $studentId = (int)($_POST['student_id'] ?? 0);
            $classId = (int)($_POST['class_id'] ?? 0);
            $type = $_POST['certificate_type'] ?? '';
            $name = trim($_POST['certificate_name'] ?? '');
            $awardTitle = trim($_POST['award_title'] ?? '');
            $achievementName = trim($_POST['achievement_name'] ?? '');
            $level = trim($_POST[$type === 'SB' ? 'star_level' : 'appreciation_level'] ?? '');
            $venue = trim($_POST['venue'] ?? '');
            $starCount = (int)($_POST['star_count'] ?? 0);
            $date = !empty($_POST['issue_date']) ? $_POST['issue_date'] : null;

            if (!$studentId || !$classId || !$date) {
                throw new RuntimeException('Please select a student, class and issue date.');
            }
            if (!in_array($type, ['SB', 'SP', 'RC'], true)) {
                throw new RuntimeException('Invalid certificate type.');
            }
            if ($type === 'SB' && ($awardTitle === '' || $achievementName === '' || $level === '' || $starCount < 1 || $starCount > 5)) {
                throw new RuntimeException('For Star Certificate, enter award title, achievement, level and select 1 to 5 stars.');
            }
            if ($type === 'SP' && ($level === '' || $venue === '' || $name === '')) {
                throw new RuntimeException('For Sijil Penghargaan, enter the programme title, programme level and venue/branch.');
            }
            // Star certificates use the award title as their record name.
            if ($type === 'SB' && $name === '') {
                $name = $awardTitle;
            }

            // Keep any previously uploaded legacy PDF; new certificates are generated from templates.
            $existingFile = null;
            if ($id > 0) {
                $findExisting = $pdo->prepare('SELECT certificate_url FROM certificate WHERE certificate_id = ?');
                $findExisting->execute([$id]);
                $existingFile = $findExisting->fetchColumn();
                if ($existingFile === false) throw new RuntimeException('Certificate record not found.');
            }

            $stmtValues = [$studentId, $classId, $type, $name, $existingFile ?: null,
                $date, $awardTitle ?: null, $achievementName ?: null, $level ?: null,
                $venue ?: null, ($type === 'SB' ? $starCount : null)];

            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE certificate SET student_id=?, class_id=?, certificate_type=?, certificate_name=?, certificate_url=?, issue_date=?, award_title=?, achievement_name=?, certificate_level=?, venue=?, star_count=? WHERE certificate_id=?");
                $stmt->execute(array_merge($stmtValues, [$id]));
                $message = 'Certificate details updated successfully.';
            } else {
                $adminId = getAdminId($pdo);
                $stmt = $pdo->prepare("INSERT INTO certificate (student_id,class_id,admin_id,certificate_type,certificate_name,certificate_url,issue_date,award_title,achievement_name,certificate_level,venue,star_count) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
                $stmt->execute([$studentId,$classId,$adminId,$type,$name,null,$date,$awardTitle ?: null,$achievementName ?: null,$level ?: null,$venue ?: null,($type === 'SB' ? $starCount : null)]);
                $message = 'Certificate created successfully. You can now preview or print the generated certificate.';
            }

            $activeTab = 'certificates';
        }

        /* DELETE CERTIFICATE */
        elseif ($action === 'delete_certificate') {

            $id = (int)($_POST['certificate_id'] ?? 0);

            $findFile = $pdo->prepare('SELECT certificate_url FROM certificate WHERE certificate_id = ?');
            $findFile->execute([$id]);
            $fileToDelete = $findFile->fetchColumn();

            $stmt = $pdo->prepare("
                DELETE FROM certificate
                WHERE certificate_id = ?
            ");
            $stmt->execute([$id]);

            if ($fileToDelete && strpos($fileToDelete, 'uploads/certificates/') === 0) {
                $localFile = __DIR__ . '/' . $fileToDelete;
                if (is_file($localFile)) { @unlink($localFile); }
            }

            $message = 'Certificate deleted successfully.';
            $activeTab = 'certificates';
        }

        /* SAVE REPORT CARD - calculated from the JAZRO weightage */
        elseif ($action === 'save_report') {

            $id = (int)($_POST['reportcard_id'] ?? 0);
            $studentId = (int)($_POST['student_id'] ?? 0);
            $classId = (int)($_POST['class_id'] ?? 0);
            $level = trim($_POST['report_level'] ?? '');
            $year = (int)($_POST['academic_year'] ?? date('Y'));
            $attendance = (float)($_POST['attendance_score'] ?? 0);
            $assessment = (float)($_POST['portal_assessment_score'] ?? 0);
            $date = !empty($_POST['report_date']) ? $_POST['report_date'] : date('Y-m-d');
            $comment = trim($_POST['comment'] ?? '');
            $topicNames = $_POST['topic_name'] ?? [];
            $topicScores = $_POST['topic_score'] ?? [];
            $softNames = $_POST['soft_skill_name'] ?? [];
            $softScores = $_POST['soft_skill_score'] ?? [];

            if (!$studentId || !$classId || $level === '') {
                throw new RuntimeException('Please select a student, class and level.');
            }
            if ($year < 2000 || $year > 2100) {
                throw new RuntimeException('Please enter a valid academic year.');
            }
            if ($attendance < 0 || $attendance > 100 || $assessment < 0 || $assessment > 100) {
                throw new RuntimeException('Attendance and portal assessment must be between 0 and 100.');
            }

            $topics = [];
            foreach ($topicNames as $i => $topicName) {
                $topicName = trim((string)$topicName);
                $score = isset($topicScores[$i]) ? (int)$topicScores[$i] : 0;
                if ($topicName === '') continue;
                if ($score < 1 || $score > 5) throw new RuntimeException('Topic achievement must be between 1 and 5 stars.');
                $topics[] = ['name' => $topicName, 'score' => $score];
            }

            $softSkillsRows = [];
            foreach ($softNames as $i => $softName) {
                $softName = trim((string)$softName);
                $score = isset($softScores[$i]) ? (int)$softScores[$i] : 0;
                if ($softName === '') continue;
                if ($score < 1 || $score > 5) throw new RuntimeException('Soft skill rating must be between 1 and 5 stars.');
                $softSkillsRows[] = ['name' => $softName, 'score' => $score];
            }
            if (!$topics) throw new RuntimeException('Please add at least one class topic and achievement rating.');
            if (!$softSkillsRows) throw new RuntimeException('Please add at least one soft skills assessment.');

            $skills = array_sum(array_column($topics, 'score')) / count($topics) / 5 * 100;
            $softskills = array_sum(array_column($softSkillsRows, 'score')) / count($softSkillsRows) / 5 * 100;
            $overall = ($attendance * 0.10) + ($skills * 0.30) + ($softskills * 0.10) + ($assessment * 0.50);
            $overall = round($overall, 2);
            $grade = $overall >= 80 ? 'A' : ($overall >= 60 ? 'B' : ($overall >= 30 ? 'C' : 'D'));

            $pdo->beginTransaction();
            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE report_card SET student_id=?, class_id=?, academic_term=?, academic_year=?, attendance_score=?, skills_score=?, softskills_score=?, portal_assessment_score=?, overall_score=?, grade=?, report_date=?, comment=?, publication_status='DRAFT' WHERE reportcard_id=?");
                $stmt->execute([$studentId,$classId,$level,$year,$attendance,$skills,$softskills,$assessment,$overall,$grade,$date,$comment ?: null,$id]);
                $reportId = $id;
                $pdo->prepare("DELETE FROM report_card_topic WHERE reportcard_id=?")->execute([$reportId]);
                $message = 'Report card updated and recalculated successfully.';
            } else {
                $stmt = $pdo->prepare("INSERT INTO report_card (student_id,class_id,academic_term,academic_year,attendance_score,skills_score,softskills_score,portal_assessment_score,overall_score,grade,report_date,comment) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
                $stmt->execute([$studentId,$classId,$level,$year,$attendance,$skills,$softskills,$assessment,$overall,$grade,$date,$comment ?: null]);
                $reportId = (int)$pdo->lastInsertId();
                $message = 'Report card generated successfully.';
            }

            $insertItem = $pdo->prepare("INSERT INTO report_card_topic (reportcard_id, topic_name, item_type, achievement_score) VALUES (?, ?, ?, ?)");
            foreach ($topics as $item) $insertItem->execute([$reportId,$item['name'],'TOPIC',$item['score']]);
            foreach ($softSkillsRows as $item) $insertItem->execute([$reportId,$item['name'],'SOFT_SKILL',$item['score']]);
            $pdo->commit();
            $activeTab = 'reports';
        }

        /* PUBLISH / UNPUBLISH REPORT CARD */
        elseif ($action === 'publish_report') {
            $id = (int)($_POST['reportcard_id'] ?? 0);
            $status = strtoupper(trim((string)($_POST['publication_status'] ?? 'PUBLISHED')));
            if ($id < 1 || !in_array($status, ['DRAFT', 'PUBLISHED'], true)) {
                throw new RuntimeException('Invalid report card publication request.');
            }
            $publishStmt = $pdo->prepare("UPDATE report_card SET publication_status = ? WHERE reportcard_id = ?");
            $publishStmt->execute([$status, $id]);
            if ($status === 'PUBLISHED') {
                try {
                    $ownerStmt = $pdo->prepare("SELECT r.student_id, s.parent_id, s.student_name FROM report_card r INNER JOIN student s ON s.student_id = r.student_id WHERE r.reportcard_id = ? LIMIT 1");
                    $ownerStmt->execute([$id]);
                    $owner = $ownerStmt->fetch(PDO::FETCH_ASSOC);
                    if ($owner && !empty($owner['parent_id'])) {
                        $noticeStmt = $pdo->prepare("INSERT INTO parent_notification (parent_id, student_id, reportcard_id, title, message) VALUES (?, ?, ?, ?, ?)");
                        $noticeStmt->execute([(int)$owner['parent_id'], (int)$owner['student_id'], $id, 'New report card published', 'A new report card for ' . $owner['student_name'] . ' is ready to view in Achievements.']);
                    }
                } catch (Throwable $notificationError) {
                    error_log('Parent report-card notification: ' . $notificationError->getMessage());
                }
            }
            $message = $status === 'PUBLISHED'
                ? 'Report card published successfully. The parent can now view it in Achievements.'
                : 'Report card moved back to Draft. It is no longer visible to the parent.';
            $activeTab = 'reports';
        }

        /* DELETE REPORT CARD */
        elseif ($action === 'delete_report') {

            $id = (int)($_POST['reportcard_id'] ?? 0);

            $pdo->beginTransaction();

            $stmt = $pdo->prepare("
                DELETE FROM report_card_topic
                WHERE reportcard_id = ?
            ");
            $stmt->execute([$id]);

            $stmt = $pdo->prepare("
                DELETE FROM report_card
                WHERE reportcard_id = ?
            ");
            $stmt->execute([$id]);

            $pdo->commit();

            $message = 'Report card deleted successfully.';
            $activeTab = 'reports';
        }
    }

} catch (Throwable $e) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $message = $e->getMessage();
    $messageType = 'error';
}

/* =========================================
   LOAD DATABASE DATA
========================================= */

$students = $pdo->query("
    SELECT student_id, student_name
    FROM student
    ORDER BY student_name
")->fetchAll(PDO::FETCH_ASSOC);

// Active class enrolments are used to narrow the class list after a student is selected.
$studentClassMap = [];
$enrolmentRows = $pdo->query("
    SELECT e.student_id, c.class_id, c.class_code, c.class_name
    FROM enrollment e
    INNER JOIN classes c ON c.class_id = e.class_id
    WHERE e.status = 'Active'
    ORDER BY c.class_code, c.class_name
")->fetchAll(PDO::FETCH_ASSOC);

foreach ($enrolmentRows as $row) {
    $sid = (string)$row['student_id'];
    if (!isset($studentClassMap[$sid])) $studentClassMap[$sid] = [];
    $studentClassMap[$sid][] = [
        'class_id' => (int)$row['class_id'],
        'label' => $row['class_code'] . ' - ' . $row['class_name']
    ];
}

$classes = $pdo->query("
    SELECT class_id, class_code, class_name
    FROM classes
    ORDER BY class_code
")->fetchAll(PDO::FETCH_ASSOC);

$certificates = $pdo->query("
    SELECT
        c.certificate_id,
        c.student_id,
        c.class_id,
        c.certificate_type,
        c.certificate_name,
        c.certificate_url,
        c.issue_date,
        c.award_title,
        c.achievement_name,
        c.certificate_level,
        c.venue,
        c.star_count,
        s.student_name,
        cl.class_code,
        cl.class_name
    FROM certificate c
    INNER JOIN student s ON s.student_id = c.student_id
    INNER JOIN classes cl ON cl.class_id = c.class_id
    ORDER BY c.certificate_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$reports = $pdo->query("
    SELECT
        r.*,
        s.student_name,
        cl.class_code,
        cl.class_name
    FROM report_card r
    INNER JOIN student s ON s.student_id = r.student_id
    INNER JOIN classes cl ON cl.class_id = r.class_id
    ORDER BY cl.class_code ASC, cl.class_name ASC, r.reportcard_id DESC
")->fetchAll(PDO::FETCH_ASSOC);

$reportClasses = [];
foreach ($reports as $reportRow) {
    $classKey = (string)$reportRow['class_id'];
    if (!isset($reportClasses[$classKey])) {
        $reportClasses[$classKey] = [
            'class_id' => (int)$reportRow['class_id'],
            'label' => $reportRow['class_code'] . ' - ' . $reportRow['class_name']
        ];
    }
}

$reportItemsById = [];
$reportItemRows = $pdo->query("SELECT reportcard_id, topic_name, item_type, achievement_score FROM report_card_topic ORDER BY report_topic_id ASC")->fetchAll(PDO::FETCH_ASSOC);
foreach ($reportItemRows as $reportItem) {
    $rid = (string)$reportItem['reportcard_id'];
    if (!isset($reportItemsById[$rid])) $reportItemsById[$rid] = ['topics' => [], 'soft' => []];
    $key = ($reportItem['item_type'] === 'SOFT_SKILL') ? 'soft' : 'topics';
    $reportItemsById[$rid][$key][] = ['name' => $reportItem['topic_name'], 'score' => (int)$reportItem['achievement_score']];
}

$totalCertificates = count($certificates);
$totalReports = count($reports);
$totalStudents = count($students);
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Student Achievements | JAZRO Admin Portal</title>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">

<style>
:root {
    --blue:#2878f5;
    --blue-dark:#1758dc;
    --navy:#163664;
    --muted:#7c8eaa;
    --line:#e4edfa;
    --bg:#f5f9ff;
}

* { box-sizing:border-box; }

body {
    margin:0;
    background:var(--bg);
    color:var(--navy);
    font-family:Inter,Arial,sans-serif;
    font-size:13px;
}

button,input,select,textarea { font:inherit; }
button { cursor:pointer; }
a { text-decoration:none; }

/* SIDEBAR */

.admin-sidebar {
    position:fixed;
    inset:0 auto 0 0;
    z-index:50;
    display:flex;
    flex-direction:column;
    width:245px;
    padding:24px 15px 17px;
    border-right:1px solid #e3edfb;
    background:#fff;
}

.admin-brand {
    display:flex;
    align-items:center;
    gap:11px;
    min-height:72px;
    padding:0 7px 20px;
    border-bottom:1px solid var(--line);
}

.admin-brand img {
    width:59px;
    height:59px;
    object-fit:contain;
    flex-shrink:0;
}

.admin-brand span {
    color:var(--blue);
    font-size:10px;
    font-weight:800;
    letter-spacing:1.6px;
}

.nav-caption {
    margin:26px 10px 12px;
    color:#91a2bb;
    font-size:9px;
    font-weight:800;
    letter-spacing:1.6px;
}

/* IMPORTANT:
   Sidebar menu is loaded from learning_activities_menu.php.
   Do not add another menu here.
*/

.admin-nav {
    display:grid;
    gap:6px;
    flex:1 1 auto;
    min-height:0;
    overflow-y:auto;
    overflow-x:hidden;
    align-content:start;
    padding-bottom:15px;
    scrollbar-width:thin;
    scrollbar-color:#dce8f8 transparent;
}

.admin-nav::-webkit-scrollbar { width:5px; }
.admin-nav::-webkit-scrollbar-thumb {
    background:#dce8f8;
    border-radius:10px;
}

.admin-nav a {
    display:flex;
    align-items:center;
    gap:12px;
    min-height:43px;
    padding:11px 13px;
    border-radius:10px;
    color:#60738f;
    font-size:12px;
    font-weight:600;
}

.admin-nav a:hover {
    background:#f0f6ff;
    color:var(--blue);
}

.admin-nav a.active {
    background:#e8f2ff;
    color:var(--blue);
    box-shadow:inset 3px 0 var(--blue);
}

.nav-icon {
    display:grid;
    width:23px;
    height:23px;
    place-items:center;
    flex-shrink:0;
    border-radius:7px;
    background:#f0f6ff;
    font-size:14px;
}

.nav-group {
    display:grid;
    gap:4px;
}

.nav-group-title {
    width:100%;
    display:flex;
    align-items:center;
    gap:12px;
    min-height:43px;
    padding:11px 13px;
    border:0;
    border-radius:10px;
    background:transparent;
    color:#60738f;
    text-align:left;
    font-size:12px;
    font-weight:600;
}

.nav-group-title:hover,
.nav-group-title.active {
    background:#e8f2ff;
    color:var(--blue);
}

.nav-chevron {
    margin-left:auto;
}

.nav-submenu {
    display:grid;
    gap:3px;
    margin:0 0 5px 35px;
    padding-left:12px;
    border-left:1px solid #dce8f8;
}

.nav-submenu[hidden] {
    display:none !important;
}

.nav-submenu a {
    min-height:auto;
    padding:9px 10px;
    font-size:10px;
}

.sidebar-bottom {
    margin-top:auto;
    padding-top:15px;
    border-top:1px solid var(--line);
}

.sidebar-bottom a {
    display:flex;
    align-items:center;
    gap:10px;
    padding:11px 12px;
    color:#60738f;
    font-size:11px;
}

.sidebar-bottom small {
    display:block;
    padding:14px 12px 0;
    color:#9aaac0;
    font-size:9px;
}

/* MAIN */

.main {
    margin-left:245px;
    min-width:0;
    min-height:100vh;
    display:flex;
    flex-direction:column;
}

.topbar {
    position:sticky;
    top:0;
    z-index:40;
    min-height:72px;
    padding:12px 30px;
    background:rgba(255,255,255,.97);
    border-bottom:1px solid var(--line);
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:15px;
}

.top-title strong {
    display:block;
    font-size:15px;
}

.top-title small {
    display:block;
    margin-top:4px;
    color:var(--muted);
    font-size:10px;
}

.top-right {
    display:flex;
    align-items:center;
    gap:13px;
}

.avatar {
    width:39px;
    height:39px;
    border-radius:50%;
    display:grid;
    place-items:center;
    background:linear-gradient(145deg,#55baff,#2870f4);
    color:#fff;
    font-weight:800;
}

.account strong { display:block;font-size:11px; }
.account small { display:block;margin-top:4px;color:var(--muted);font-size:10px; }

.mobile-menu {
    display:none;
    width:38px;
    height:38px;
    border:1px solid var(--line);
    border-radius:10px;
    background:#fff;
    color:var(--blue);
}

.backdrop { display:none; }

.content {
    width:100%;
    max-width:1700px;
    margin:0 auto;
    padding:24px 30px;
}

.intro {
    display:flex;
    justify-content:space-between;
    align-items:flex-end;
    flex-wrap:wrap;
    gap:18px;
    margin-bottom:19px;
}

.eyebrow {
    display:inline-block;
    padding:10px 17px;
    margin-bottom:9px;
    border-radius:25px;
    background:#fff;
    color:var(--blue);
    font-size:9px;
    font-weight:800;
    letter-spacing:1.6px;
}

.intro h1 {
    margin:0;
    font-size:27px;
    letter-spacing:-.8px;
}

.intro p {
    margin:8px 0 0;
    color:var(--muted);
    font-size:12px;
}

/* SUMMARY */

.stats {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:14px;
    margin-bottom:20px;
}

.stat-card {
    padding:18px;
    border:1px solid var(--line);
    border-radius:14px;
    background:#fff;
}

.stat-top {
    display:flex;
    align-items:center;
    justify-content:space-between;
    color:var(--muted);
    font-size:10px;
    font-weight:700;
}

.stat-icon {
    width:38px;
    height:38px;
    display:grid;
    place-items:center;
    border-radius:11px;
    background:#eaf2ff;
    font-size:18px;
}

.stat-number {
    display:block;
    margin-top:12px;
    font-size:27px;
    font-weight:800;
}

/* TABS */

.tabs {
    display:flex;
    gap:7px;
    padding:6px;
    margin-bottom:18px;
    border:1px solid var(--line);
    border-radius:13px;
    background:#fff;
}

.tab {
    flex:1;
    padding:12px;
    border:0;
    border-radius:9px;
    background:transparent;
    color:#71839d;
    font-size:11px;
    font-weight:700;
}

.tab.active {
    background:#e8f2ff;
    color:var(--blue);
}

.panel { display:none; }
.panel.active { display:block; }

.panel-card {
    padding:24px;
    border:1px solid var(--line);
    border-radius:16px;
    background:#fff;
    box-shadow:0 8px 25px rgba(36,91,160,.035);
}

.panel-heading {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:15px;
}

.panel-heading h2 {
    margin:0;
    font-size:18px;
}

.panel-heading p {
    margin:6px 0 0;
    color:var(--muted);
    font-size:10px;
}

.primary {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    padding:12px 16px;
    border:0;
    border-radius:10px;
    background:var(--blue);
    color:#fff;
    font-size:11px;
    font-weight:700;
}

.primary:hover { background:var(--blue-dark); }

.secondary {
    padding:10px 13px;
    border:1px solid var(--line);
    border-radius:9px;
    background:#fff;
    color:#627590;
    font-size:11px;
    font-weight:600;
}

/* TABLE */

.search {
    width:100%;
    max-width:440px;
    height:43px;
    padding:0 13px;
    margin-bottom:13px;
    border:1px solid var(--line);
    border-radius:10px;
    background:#fff;
    outline:none;
    font-size:11px;
}

.table-wrap {
    overflow-x:auto;
    border:1px solid var(--line);
    border-radius:13px;
    background:#fff;
}

table {
    width:100%;
    min-width:760px;
    border-collapse:collapse;
}

th,td {
    padding:14px 15px;
    text-align:left;
    border-bottom:1px solid #edf2fa;
}

th {
    background:#f8fbff;
    color:#71839d;
    font-size:9px;
    text-transform:uppercase;
    letter-spacing:.7px;
}

td {
    color:#425976;
    font-size:11px;
}

tbody tr:last-child td { border-bottom:0; }

.name {
    color:var(--navy);
    font-weight:700;
}

.subtext {
    display:block;
    margin-top:4px;
    color:var(--muted);
    font-size:10px;
}

.pill {
    display:inline-block;
    padding:6px 9px;
    border-radius:7px;
    background:#eaf2ff;
    color:var(--blue);
    font-size:9px;
    font-weight:800;
}

.action-btn {
    padding:7px 9px;
    border:1px solid var(--line);
    border-radius:7px;
    background:#fff;
    color:#60738f;
    font-size:10px;
}

.delete-btn:hover {
    background:#fff0f1;
    color:#dc5261;
}

.empty {
    padding:40px;
    text-align:center;
    color:var(--muted);
}

/* FORMS */

.form-card {
    display:none;
    margin-bottom:20px;
    padding:22px;
    border:1px solid var(--line);
    border-radius:14px;
    background:#fbfdff;
}

.form-card.show { display:block; }

.form-card h3 {
    margin:0 0 18px;
    font-size:16px;
}

.form-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:15px;
}

.form-group {
    display:flex;
    flex-direction:column;
    gap:7px;
}

.form-group.full { grid-column:1/-1; }

.form-group label {
    color:#425976;
    font-size:10px;
    font-weight:700;
}

.form-control {
    width:100%;
    min-height:41px;
    padding:10px 12px;
    border:1px solid var(--line);
    border-radius:8px;
    background:#fff;
    color:var(--navy);
    outline:none;
    font-size:11px;
}

textarea.form-control {
    min-height:75px;
    resize:vertical;
}

.form-actions {
    display:flex;
    justify-content:flex-end;
    gap:9px;
    margin-top:18px;
}

.notice {
    padding:12px 15px;
    margin-bottom:16px;
    border-radius:9px;
    font-size:11px;
}

.notice.success {
    background:#e5f8ef;
    color:#13885a;
}

.notice.error {
    background:#fff0f1;
    color:#c74655;
}

/* RESPONSIVE */

@media(max-width:760px) {

    .admin-sidebar {
        width:245px;
        height:100dvh;
        transform:translateX(-105%);
        transition:transform .25s;
    }

    .admin-sidebar.open {
        transform:translateX(0);
    }

    .backdrop {
        position:fixed;
        inset:0;
        z-index:45;
        display:block;
        background:rgba(20,45,80,.25);
        opacity:0;
        pointer-events:none;
    }

    .backdrop.show {
        opacity:1;
        pointer-events:auto;
    }

    .main { margin-left:0; }

    .mobile-menu {
        display:grid;
        place-items:center;
        flex-shrink:0;
    }

    .topbar {
        min-height:62px;
        padding:10px 15px;
    }

    .top-title { flex:1; }
    .account { display:none; }

    .content { padding:20px 15px; }

    .intro h1 { font-size:23px; }

    .stats { grid-template-columns:1fr; }

    .form-grid { grid-template-columns:1fr; }

    .form-group.full { grid-column:auto; }

    .panel-card { padding:17px; }
}

/* SEARCHABLE STUDENT PICKER */
.student-picker { position:relative; }
.student-picker .form-control { padding-right:38px; }
.student-results {
    display:none; position:absolute; top:calc(100% + 5px); left:0; right:0; z-index:30;
    max-height:220px; overflow-y:auto; background:#fff; border:1px solid var(--line);
    border-radius:10px; box-shadow:0 10px 25px rgba(22,54,100,.12);
}
.student-results.show { display:block; }
.student-result {
    display:block; width:100%; padding:11px 13px; border:0; border-bottom:1px solid #edf2fa;
    background:#fff; color:var(--navy); text-align:left; cursor:pointer;
}
.student-result:last-child { border-bottom:0; }
.student-result:hover { background:#f0f6ff; }
.student-result strong { display:block; font-size:11px; }
.student-result small { display:block; margin-top:4px; color:var(--muted); font-size:9px; }
.student-no-result { padding:13px; color:var(--muted); font-size:10px; }
.student-hint { margin-top:5px; color:var(--muted); font-size:9px; }



/* =========================================
   JAZRO MODERN BLUE VISUAL POLISH
   Presentation only - existing PHP/JS logic unchanged
========================================= */
:root {
    --blue:#246ff2;
    --blue-dark:#1557d6;
    --navy:#15345f;
    --muted:#7185a4;
    --line:#dce7f6;
    --bg:#f3f7fd;
}

body { background:var(--bg); color:var(--navy); }

.topbar {
    box-shadow:0 3px 14px rgba(24,65,125,.035);
}

.content { padding-top:27px; padding-bottom:34px; }

.intro { margin-bottom:22px; }
.intro h1 {
    color:#15345f;
    font-size:29px;
    font-weight:800;
    letter-spacing:-.9px;
}
.intro p { color:#7185a4; font-size:12px; }

.stats { gap:16px; }
.stat-card {
    position:relative;
    overflow:hidden;
    min-height:137px;
    padding:20px 21px;
    border:1px solid #dce8f8;
    border-radius:16px;
    background:linear-gradient(135deg,#fff 0%,#fbfdff 100%);
    box-shadow:0 8px 22px rgba(31,83,151,.055);
    transition:transform .18s ease, box-shadow .18s ease;
}
.stat-card:hover {
    transform:translateY(-2px);
    box-shadow:0 12px 26px rgba(31,83,151,.09);
}
.stat-card::after {
    content:"";
    position:absolute;
    right:-28px;
    bottom:-44px;
    width:112px;
    height:112px;
    border-radius:50%;
    background:rgba(36,111,242,.045);
}
.stat-top { color:#647b9d; font-size:10px; }
.stat-icon {
    width:42px;
    height:42px;
    border:1px solid #dce9ff;
    border-radius:13px;
    background:#eaf2ff;
    color:#246ff2;
}
.stat-number {
    margin-top:13px;
    color:#15345f;
    font-size:30px;
    line-height:1;
    letter-spacing:-.7px;
}

.tabs {
    gap:8px;
    padding:7px;
    border:1px solid #dce7f6;
    border-radius:14px;
    background:#fff;
    box-shadow:0 5px 16px rgba(31,83,151,.035);
}
.tab {
    min-height:43px;
    border-radius:10px;
    color:#6e82a0;
    font-size:11px;
    transition:background .18s ease,color .18s ease,box-shadow .18s ease;
}
.tab:hover { background:#f1f6ff; color:#246ff2; }
.tab.active {
    background:linear-gradient(135deg,#e8f1ff 0%,#dceaff 100%);
    color:#155fdc;
    box-shadow:inset 0 0 0 1px #d4e4ff;
}

.panel-card {
    padding:25px;
    border:1px solid #dce7f6;
    border-radius:18px;
    background:#fff;
    box-shadow:0 10px 28px rgba(31,83,151,.055);
}
.panel-heading { margin-bottom:18px; }
.panel-heading h2 { color:#173963; font-size:19px; font-weight:800; }
.panel-heading p { color:#7a8eaa; font-size:11px; }

.primary {
    min-height:42px;
    padding:12px 18px;
    border-radius:10px;
    background:linear-gradient(135deg,#3283ff 0%,#2168ed 100%);
    box-shadow:0 5px 12px rgba(36,111,242,.16);
    transition:transform .18s ease,box-shadow .18s ease,background .18s ease;
}
.primary:hover {
    background:linear-gradient(135deg,#2675f2 0%,#1557d6 100%);
    transform:translateY(-1px);
    box-shadow:0 7px 16px rgba(36,111,242,.22);
}
.secondary,.action-btn {
    border-color:#dce7f6;
    border-radius:8px;
    transition:background .16s ease,border-color .16s ease,color .16s ease;
}
.secondary:hover,.action-btn:hover {
    border-color:#b9d2fa;
    background:#f1f6ff;
    color:#2168ed;
}

.search {
    min-height:44px;
    border-color:#dce7f6;
    border-radius:10px;
    color:#29486f;
    transition:border-color .16s ease,box-shadow .16s ease;
}
.search:focus,.form-control:focus {
    border-color:#78aaf8;
    box-shadow:0 0 0 3px rgba(36,111,242,.10);
}
.table-wrap {
    border:1px solid #dce7f6;
    border-radius:13px;
    box-shadow:0 4px 14px rgba(31,83,151,.025);
}
table { border-collapse:separate; border-spacing:0; }
th,td { padding:15px 16px; }
th {
    background:#f1f6fd;
    color:#587294;
    font-size:9px;
    letter-spacing:.85px;
}
td { color:#49617f; }
tbody tr { transition:background .15s ease; }
tbody tr:hover td { background:#f7faff; }
tbody tr:last-child td { border-bottom:0; }
.name { color:#173963; }
.pill {
    border:1px solid #dce9ff;
    border-radius:7px;
    background:#eaf2ff;
    color:#2168ed;
}

.form-card {
    border-color:#dce7f6;
    border-radius:14px;
    background:linear-gradient(145deg,#fbfdff 0%,#f6f9ff 100%);
    box-shadow:inset 0 1px 0 rgba(255,255,255,.9);
}
.form-card h3 { color:#173963; font-size:16px; }
.form-control {
    border-color:#dce7f6;
    border-radius:9px;
    color:#29486f;
}
.form-group label { color:#49617f; }
.notice {
    border:1px solid transparent;
    border-radius:10px;
    box-shadow:0 3px 10px rgba(20,70,120,.025);
}
.notice.success { border-color:#c9efdf; background:#e8f8f1; color:#147a55; }
.notice.error { border-color:#f6d4d8; background:#fff1f2; color:#bd3e4d; }

.student-results {
    border-color:#dce7f6;
    box-shadow:0 12px 28px rgba(22,54,100,.14);
}
.student-result:hover { background:#f0f6ff; }

@media(max-width:760px) {
    .intro h1 { font-size:24px; }
    .panel-card { padding:17px; }
    .stat-card { min-height:115px; }
}


/* =========================================
   JAZRO STUDENT ACHIEVEMENTS — REDESIGNED UI
   Visual-only overrides; PHP processing and JS behavior remain intact.
========================================= */
:root {
    --blue:#1769e8;
    --blue-dark:#104fb8;
    --navy:#102f59;
    --muted:#7185a2;
    --line:#dce7f5;
    --bg:#f2f6fc;
}

body {
    background:
      radial-gradient(circle at 92% 4%, rgba(65,135,245,.09), transparent 24rem),
      #f2f6fc;
}

.topbar {
    min-height:78px;
    padding:14px 34px;
    background:rgba(255,255,255,.96);
    border-bottom:1px solid #dce7f5;
    box-shadow:0 5px 18px rgba(18,55,105,.045);
}

.content { padding:30px 34px 42px; }

.intro {
    position:relative;
    align-items:center;
    margin:0 0 25px;
    padding:7px 0 2px 19px;
}
.intro::before {
    content:"";
    position:absolute;
    left:0;
    top:8px;
    bottom:7px;
    width:5px;
    border-radius:8px;
    background:linear-gradient(180deg,#56a0ff,#1769e8);
}
.eyebrow {
    margin:0 0 10px;
    padding:7px 12px;
    border:1px solid #d7e6ff;
    background:#e8f1ff;
    color:#1769e8;
    font-size:9px;
    letter-spacing:1.35px;
}
.intro h1 {
    color:#102f59;
    font-size:30px;
    font-weight:800;
    letter-spacing:-1.1px;
}
.intro p { margin-top:7px; color:#7387a4; font-size:12px; }

.stats {
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:18px;
    margin-bottom:23px;
}
.stat-card {
    min-height:146px;
    position:relative;
    isolation:isolate;
    overflow:hidden;
    padding:22px 23px;
    border:1px solid #dce7f5;
    border-radius:18px;
    background:#fff;
    box-shadow:0 9px 25px rgba(22,64,120,.055);
}
.stat-card::before {
    content:"";
    position:absolute;
    z-index:-1;
    right:-30px;
    bottom:-60px;
    width:170px;
    height:170px;
    border-radius:50%;
    background:var(--stat-tint, #edf4ff);
}
.stat-card:nth-child(1) { --stat-tint:#eaf2ff; }
.stat-card:nth-child(2) { --stat-tint:#e9f8f5; }
.stat-card:nth-child(3) { --stat-tint:#f1edff; }
.stat-top {
    color:#607795;
    font-size:11px;
    font-weight:700;
    letter-spacing:.1px;
}
.stat-icon {
    width:46px;
    height:46px;
    border:1px solid #dce8ff;
    border-radius:14px;
    background:#edf4ff;
    box-shadow:0 4px 10px rgba(29,91,170,.06);
    font-size:19px;
}
.stat-card:nth-child(2) .stat-icon { background:#e9f8f5; border-color:#d2eee7; }
.stat-card:nth-child(3) .stat-icon { background:#f1edff; border-color:#e2dcff; }
.stat-number {
    margin-top:17px;
    color:#102f59;
    font-size:34px;
    line-height:1;
    font-weight:800;
    letter-spacing:-1px;
}

.tabs {
    gap:9px;
    padding:7px;
    margin-bottom:20px;
    border:1px solid #dce7f5;
    border-radius:15px;
    background:#e8eef8;
    box-shadow:inset 0 1px 2px rgba(17,48,91,.035);
}
.tab {
    min-height:47px;
    border:1px solid transparent;
    border-radius:11px;
    color:#627995;
    font-size:11px;
    font-weight:700;
    transition:all .18s ease;
}
.tab:hover { background:rgba(255,255,255,.7); color:#1769e8; }
.tab.active {
    border-color:#d6e5ff;
    background:#fff;
    color:#145ed1;
    box-shadow:0 4px 12px rgba(26,75,140,.09);
}

.panel-card {
    padding:27px;
    border:1px solid #dce7f5;
    border-radius:20px;
    background:#fff;
    box-shadow:0 12px 30px rgba(22,64,120,.06);
}
.panel-heading {
    padding-bottom:18px;
    margin-bottom:18px;
    border-bottom:1px solid #edf2f9;
}
.panel-heading h2 {
    color:#102f59;
    font-size:20px;
    font-weight:800;
    letter-spacing:-.4px;
}
.panel-heading p { color:#788ca8; font-size:11px; }
.primary {
    min-height:43px;
    padding:12px 19px;
    border-radius:11px;
    background:linear-gradient(135deg,#3285ff,#1765e8);
    box-shadow:0 6px 15px rgba(23,105,232,.2);
    font-size:11px;
}
.primary:hover {
    background:linear-gradient(135deg,#2477f0,#104fb8);
    transform:translateY(-1px);
    box-shadow:0 9px 19px rgba(23,105,232,.24);
}

.search {
    max-width:480px;
    min-height:46px;
    margin-bottom:16px;
    padding:0 15px;
    border:1px solid #d9e5f4;
    border-radius:11px;
    background:#f9fbfe;
    color:#25466f;
}
.search::placeholder { color:#91a1b7; }
.search:focus,.form-control:focus {
    border-color:#72a6f7;
    background:#fff;
    box-shadow:0 0 0 4px rgba(36,111,242,.10);
}
.table-wrap {
    overflow-x:auto;
    overflow-y:hidden;
    border:1px solid #dce7f5;
    border-radius:15px;
    background:#fff;
    box-shadow:0 5px 16px rgba(25,68,125,.035);
    -webkit-overflow-scrolling:touch;
}
table { border-collapse:separate; border-spacing:0; }
th {
    padding:15px 16px;
    background:#edf3fb;
    color:#526d90;
    font-size:9px;
    font-weight:800;
    letter-spacing:.9px;
}
td { padding:16px; color:#506783; font-size:11px; }
tbody tr:nth-child(even) td { background:#fbfcff; }
tbody tr:hover td { background:#f0f6ff; }
tbody tr:last-child td { border-bottom:0; }
.name { color:#15365f; font-weight:750; }
.pill {
    padding:6px 10px;
    border:1px solid #d5e5ff;
    border-radius:20px;
    background:#eaf2ff;
    color:#1769e8;
    font-weight:800;
}
.action-btn {
    white-space:nowrap;
    padding:8px 11px;
    border:1px solid #d9e5f4;
    border-radius:8px;
    background:#fff;
    color:#476384;
    font-weight:650;
}
.action-btn:hover { border-color:#b8d2fa; background:#edf4ff; color:#1769e8; }
/* Keep report-card action buttons comfortably separated. */
#reportTable th:last-child {
    text-align: center;
}
#reportTable td.report-action-cell {
    min-width: 320px;
    white-space: nowrap;
    padding-left: 24px;
    padding-right: 24px;
    text-align: center;
    vertical-align: middle;
}
#reportTable .report-action-buttons {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 12px;
    flex-wrap: nowrap;
    min-width: max-content;
    margin: 0 auto;
}
#reportTable .report-action-buttons form { margin: 0; }
#reportTable .report-action-buttons .action-btn { flex: 0 0 auto; }
.delete-btn:hover { border-color:#f4cbd0; background:#fff0f1; color:#c83e50; }
.empty { padding:48px 25px; color:#7b8fa9; font-size:12px; }

.form-card {
    padding:24px;
    border:1px solid #dbe7f6;
    border-radius:16px;
    background:linear-gradient(145deg,#f9fbff,#f2f7ff);
    box-shadow:inset 0 1px 0 #fff;
}
.form-card h3 { margin-bottom:20px; color:#15365f; font-size:17px; }
.form-grid { gap:17px; }
.form-group label { color:#3e5b7d; font-size:10px; font-weight:750; }
.form-control {
    min-height:44px;
    border:1px solid #d9e5f4;
    border-radius:10px;
    background:#fff;
    color:#25466f;
}
textarea.form-control { min-height:88px; }
.secondary { min-height:40px; padding:10px 15px; }
.notice { padding:13px 16px; border-radius:11px; font-weight:600; }
.notice.success { border:1px solid #c9ebdc; background:#e8f8f1; color:#147a55; }
.notice.error { border:1px solid #f3d2d6; background:#fff0f2; color:#bd3e4d; }
.student-results { border:1px solid #d9e5f4; border-radius:12px; }
.student-result { padding:13px 15px; }
.student-result:hover { background:#edf4ff; }

@media(max-width:1000px) {
    .content { padding:24px 22px 32px; }
    .panel-card { padding:22px; }
}
@media(max-width:760px) {
    .content { padding:20px 15px 28px; }
    .intro h1 { font-size:25px; }
    .stats { grid-template-columns:1fr; gap:12px; }
    .stat-card { min-height:120px; }
    .tabs { flex-direction:column; }
    .panel-card { padding:17px; }
    .panel-heading { align-items:flex-start; }
    .form-card { padding:17px; }
}


/* Report-card builder */
.report-items-block{padding:15px;border:1px solid #dce8f8;border-radius:12px;background:#f8fbff}
.report-section-title{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}
.report-section-title strong{display:block;color:#173963;font-size:12px}
.report-section-title small{display:block;color:#71839d;font-size:10px;margin-top:4px}
.report-dynamic-rows{display:grid;gap:8px}
.report-dynamic-row{display:grid;grid-template-columns:minmax(0,1fr) 190px 34px;gap:8px;align-items:center}
.remove-report-row{height:39px;border:1px solid #f2d7dc;border-radius:8px;background:#fff5f6;color:#c44758;font-size:20px;line-height:1}
.calculated-field{background:#edf4ff!important;color:#174e9b!important;font-weight:800!important}
@media(max-width:760px){.report-dynamic-row{grid-template-columns:1fr 130px 34px}.report-section-title{align-items:flex-start;flex-direction:column}}


/* STUDENT ACHIEVEMENTS HERO — styled to match Online Recording */
.content { padding-top:30px; }
.intro { display:block; margin-bottom:24px; }
.achievement-hero {
    position:relative;
    min-height:178px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    overflow:hidden;
    padding:28px 32px;
    border-radius:20px;
    color:#fff;
    background:linear-gradient(110deg,#246ff0 0%,#438ff3 55%,#67c4ed 100%);
    box-shadow:0 12px 26px rgba(43,119,226,.13);
}
.achievement-hero::before, .achievement-hero::after {
    content:""; position:absolute; border:1px solid rgba(255,255,255,.16);
    border-radius:50%; pointer-events:none;
}
.achievement-hero::before { width:250px;height:250px;right:110px;top:-145px; }
.achievement-hero::after { width:190px;height:190px;right:-15px;bottom:-135px; }
.achievement-hero-copy { position:relative; z-index:1; max-width:760px; }
.achievement-hero-label {
    display:inline-flex; align-items:center; padding:8px 13px;
    border:1px solid rgba(255,255,255,.38); border-radius:30px;
    background:rgba(255,255,255,.14); color:#fff;
    font-size:9px; font-weight:800; letter-spacing:1.4px;
}
.achievement-hero h1 { margin:17px 0 8px; color:#fff; font-size:25px;
    line-height:1.2; letter-spacing:-.5px; font-weight:800; }
.achievement-hero p { margin:0; color:rgba(255,255,255,.94); font-size:12px; }
.achievement-hero-art { position:relative; width:150px;height:120px;flex:0 0 150px;
    display:grid;place-items:center; }
.hero-orbit { position:absolute; display:block; border:1px solid rgba(255,255,255,.23);border-radius:50%; }
.hero-orbit-one { width:142px;height:142px; }
.hero-orbit-two { width:96px;height:96px; }
.hero-trophy { width:76px;height:76px;display:grid;place-items:center;
    border:1px solid rgba(255,255,255,.35);border-radius:22px;
    background:rgba(255,255,255,.18);font-size:38px; }
.stats { grid-template-columns:repeat(2,minmax(0,1fr)); gap:18px; margin-bottom:22px; }
.stat-card { min-height:112px; padding:20px 24px; border-radius:17px;
    box-shadow:0 8px 22px rgba(31,74,130,.045); }
.stat-top { font-size:11px; }
.stat-number { margin-top:10px; font-size:31px; }
@media (max-width:700px) {
    .achievement-hero { min-height:160px;padding:22px; }
    .achievement-hero h1 { font-size:21px; }
    .achievement-hero-art { width:76px;height:76px;flex-basis:76px; }
    .hero-orbit-one { width:82px;height:82px; }
    .hero-orbit-two { width:58px;height:58px; }
    .hero-trophy { width:52px;height:52px;border-radius:15px;font-size:27px; }
    .stats { grid-template-columns:1fr; }
}


/* STUDENTS PAGE TOPBAR STANDARD */
.admin-topbar {
    position: sticky;
    top: 0;
    z-index: 50;
    height: 72px;
    padding: 0 30px;
    background: rgba(255,255,255,.96);
    border-bottom: 1px solid var(--line);
    display: flex;
    justify-content: space-between;
    align-items: center;
    backdrop-filter: blur(12px);
}
.topbar-left { display:flex; align-items:center; gap:12px; }
.topbar-page {
    display:flex;
    flex-direction:column;
    gap:4px;
    color:var(--navy);
    font-size:16px;
    line-height:1.2;
    font-weight:800;
}
.topbar-page span {
    color:var(--muted);
    font-size:10px;
    line-height:1.4;
    font-weight:400;
}
.admin-topbar .topbar-right { display:flex; align-items:center; gap:13px; }
.admin-topbar .icon-button {
    position:relative;
    width:39px;
    height:39px;
    border:1px solid var(--line);
    border-radius:12px;
    background:#fff;
    color:var(--blue);
    font-size:17px;
    cursor:pointer;
}
.admin-topbar .icon-button:hover { background:#f3f8ff; border-color:#cbdcf5; }
.admin-topbar .notification-dot {
    position:absolute;
    width:7px;
    height:7px;
    background:#ff8292;
    border-radius:50%;
    top:7px;
    right:7px;
    border:1px solid #fff;
}
.admin-profile { display:flex; align-items:center; gap:10px; }
.admin-avatar {
    width:39px;
    height:39px;
    border-radius:50%;
    background:linear-gradient(145deg,#55baff,#2870f4);
    color:#fff;
    display:grid;
    place-items:center;
    font-weight:800;
    font-size:13px;
    flex-shrink:0;
}
.admin-name { display:block; font-size:11px; font-weight:700; color:var(--navy); }
.admin-role { display:block; font-size:10px; color:var(--muted); margin-top:4px; }
.admin-topbar .mobile-menu {
    display:none;
    width:38px;
    height:38px;
    border:1px solid var(--line);
    border-radius:10px;
    background:#fff;
    color:var(--blue);
    font-size:19px;
    cursor:pointer;
    flex-shrink:0;
}
@media (max-width:900px) {
    .admin-topbar { height:66px; }
    .admin-topbar .mobile-menu { display:grid; place-items:center; }
}
@media (max-width:650px) {
    .admin-topbar { padding:0 14px; }
    .admin-topbar .topbar-right { gap:9px; }
    .admin-profile > div:last-child { display:none; }
}


/* Student Achievements heading — aligned with the Learning Materials/Blooket pages */
.content {
    padding: 24px 30px 35px !important;
}
.intro {
    display: block !important;
    margin: 0 0 19px !important;
    padding: 0 !important;
}
.intro::before { display: none !important; }
.achievement-hero {
    display: block !important;
    position: static !important;
    min-height: 0 !important;
    overflow: visible !important;
    padding: 0 !important;
    border: 0 !important;
    border-radius: 0 !important;
    color: var(--navy) !important;
    background: transparent !important;
    box-shadow: none !important;
}
.achievement-hero::before,
.achievement-hero::after { display: none !important; }
.achievement-hero-copy { position: static !important; }
.achievement-hero-label {
    display: inline-block !important;
    margin: 0 0 9px !important;
    padding: 10px 17px !important;
    border: 0 !important;
    border-radius: 25px !important;
    background: #fff !important;
    color: var(--blue) !important;
    font-size: 9px !important;
    font-weight: 800 !important;
    letter-spacing: 1.6px !important;
}
.achievement-hero h1 {
    margin: 0 !important;
    color: var(--navy) !important;
    font-size: 27px !important;
    font-weight: 700 !important;
    letter-spacing: -.8px !important;
    line-height: 1.25 !important;
}
.achievement-hero p {
    margin: 8px 0 0 !important;
    color: var(--muted) !important;
    font-size: 12px !important;
    line-height: 1.7 !important;
}
.achievement-hero-art { display: none !important; }
@media(max-width:760px) {
    .content { padding: 20px 15px 28px !important; }
    .achievement-hero h1 { font-size: 23px !important; }
}


.report-class-filter{border:1px solid #d5e2f3;background:#fff;color:#315276;border-radius:9px;padding:9px 13px;font-weight:700;cursor:pointer;font-size:13px}
.report-class-filter:hover,.report-class-filter.active{background:#eaf2ff;border-color:#8eb8f5;color:#1769d2}
.report-select-cell{width:42px;text-align:center}
.report-select-cell input{width:16px;height:16px;cursor:pointer;accent-color:#2675e8}
@media print{.report-list-tools,.report-class-nav,.report-select-cell{display:none!important}}


/* JAZRO Report Cards visual refresh: stronger navy, blue and clean neutrals */
#reportTable {
    width:100%; min-width:1180px; border-collapse:separate; border-spacing:0;
    background:#fff; border:1px solid #d7e2ee; border-radius:14px; overflow:hidden;
}
#reportTable thead th {
    background:#173b68 !important; color:#fff !important;
    font-size:11px !important; font-weight:800 !important; letter-spacing:.7px;
    padding:18px 14px !important; border-bottom:3px solid #2f80df !important;
    white-space:nowrap;
    text-align:center !important;
}
#reportTable tbody tr[data-class-group] td {
    background:#fff !important; color:#42566f !important; font-size:13px !important;
    padding:18px 14px !important; border-bottom:1px solid #e5ebf2 !important;
    vertical-align:middle;
    text-align:center !important;
}
#reportTable tbody tr[data-class-group] td:nth-child(2) { text-align:left !important; }
#reportTable tbody tr[data-class-group] td.report-select-cell,
#reportTable tbody tr[data-class-group] td.report-action-cell { text-align:center !important; }
#reportTable tbody tr[data-class-group]:nth-child(even) td { background:#f7f9fc !important; }
#reportTable tbody tr[data-class-group]:hover td { background:#edf5ff !important; }
/* Keep each class divider label aligned to the left, independent of column alignment rules. */
#reportTable tbody tr.report-class-group > td,
#reportTable tbody tr.report-class-group > td[colspan] {
    text-align: left !important;
    padding-left: 22px !important;
}

#reportTable tbody tr.report-class-group td {
    background:#e8f1fc !important; color:#173b68 !important;
    font-size:13px !important; font-weight:800 !important;
    padding:16px 20px !important; border-top:2px solid #cbdcf0 !important;
    border-bottom:1px solid #cbdcf0 !important; border-left:4px solid #2878d7 !important;
}
#reportTable .name { color:#183b63 !important; font-size:13px !important; font-weight:800 !important; }
#reportTable .subtext { color:#7a899b !important; font-size:12px !important; }
#reportTable .pill { background:#e8f1ff !important; border:1px solid #c8dcf7 !important; color:#1768bd !important; }
#reportTable .report-select-cell input[type=checkbox] { width:18px; height:18px; accent-color:#2878d7; cursor:pointer; }
#reportTable td.report-action-cell { min-width:340px; text-align:center !important; }
#reportTable .report-action-buttons { justify-content:center !important; align-items:center !important; gap:12px !important; }
#reportTable .action-btn { color:#24496f; background:#fff; border:1px solid #cbd8e7; border-radius:8px; }
#reportTable .action-btn:hover { color:#145fb4; background:#edf5ff; border-color:#8eb8e8; }
.report-list-tools label { color:#284766 !important; font-weight:800 !important; }
#reportClassFilter, #reportSearchInput { border:1px solid #ccd9e8 !important; background:#fff !important; color:#294765 !important; border-radius:10px !important; box-shadow:0 1px 2px rgba(20,48,80,.04); }
#reportClassFilter:focus, #reportSearchInput:focus { outline:none; border-color:#4389dc !important; box-shadow:0 0 0 3px rgba(52,129,216,.13) !important; }
.report-list-tools button.primary { border-radius:10px !important; box-shadow:0 4px 12px rgba(28,93,164,.14); }
#saveSelectedReportsBtn { background:#16845b !important; border-color:#16845b !important; }
#saveSelectedReportsBtn:hover { background:#116b49 !important; }

</style>
</head>

<body>

<!-- ======================================
     SIDEBAR
     USING SHARED MENU FILE
====================================== -->

<aside class="admin-sidebar" id="sidebar">

    <a class="admin-brand" href="dashboard.php">
        <img src="assets/images/jazro-logo.png" alt="JAZRO Logo">
        <span>ADMIN PORTAL</span>
    </a>

    <p class="nav-caption">MAIN MENU</p>

    <?php include __DIR__ . '/learning_activities_menu.php'; ?>

    <div class="sidebar-bottom">

        <a href="index.php" class="logout-link">
            <span class="nav-icon">↪</span>
            Log Out
        </a>

        <small>JAZRO ROBOTIC ACADEMY · 2026</small>

    </div>

</aside>

<div class="backdrop" id="backdrop"></div>


<!-- MAIN CONTENT -->
<main class="main">

    <header class="admin-topbar">
    <div class="topbar-left">
        <button class="mobile-menu" id="mobileMenu" aria-label="Open navigation" type="button">☰</button>
        <div class="topbar-page">
            Student Achievements
            <span>Manage student certificates and report cards</span>
        </div>
    </div>
    <div class="topbar-right">
        <button class="icon-button" type="button" aria-label="Notifications">♧<span class="notification-dot"></span></button>
        <div class="admin-profile">
            <div class="admin-avatar">A</div>
            <div><div class="admin-name">Admin</div><div class="admin-role">Administrator</div></div>
        </div>
    </div>
</header>


    <section class="content">

        <div class="intro">
            <div class="achievement-hero">
                <div class="achievement-hero-copy">
                    <span class="achievement-hero-label">ACADEMIC MANAGEMENT</span>
                    <h1>Student Achievements</h1>
                    <p>Manage student certificates and report cards in one place.</p>
                </div>
            </div>
        </div>


        <?php if ($message !== ''): ?>
            <div class="notice <?= h($messageType) ?>">
                <?= h($message) ?>
            </div>
        <?php endif; ?>


        <!-- SUMMARY CARDS -->
        <section class="stats">

            <div class="stat-card">
                <div class="stat-top">
                    Total Certificates
                    <span class="stat-icon">🏆</span>
                </div>

                <span class="stat-number"><?= $totalCertificates ?></span>
            </div>


            <div class="stat-card">
                <div class="stat-top">
                    Total Report Cards
                    <span class="stat-icon">📊</span>
                </div>

                <span class="stat-number"><?= $totalReports ?></span>
            </div>


        </section>


        <!-- TABS -->
        <div class="tabs">

            <button type="button"
                    class="tab <?= $activeTab === 'certificates' ? 'active' : '' ?>"
                    onclick="switchTab('certificates', this)">
                🏆 Certificates
            </button>

            <button type="button"
                    class="tab <?= $activeTab === 'reports' ? 'active' : '' ?>"
                    onclick="switchTab('reports', this)">
                📊 Report Cards
            </button>

        </div>


        <!-- =================================
             CERTIFICATES
        ================================== -->

        <section class="panel <?= $activeTab === 'certificates' ? 'active' : '' ?>"
                 id="certificates">

            <div class="panel-card">

                <div class="panel-heading">

                    <div>
                        <h2>Certificates</h2>
                        <p>Manage certificates issued to students.</p>
                    </div>

                    <button type="button" class="primary"
                            onclick="openCertificateForm()">
                        + Add Certificate
                    </button>

                </div>


                <!-- CERTIFICATE FORM -->
                <div class="form-card" id="certificateForm">

                    <h3 id="certificateFormTitle">Add New Certificate</h3>

                    <form method="POST" enctype="multipart/form-data">

                        <input type="hidden" name="action" value="save_certificate">
                        <input type="hidden" name="certificate_id" id="certificate_id">

                        <div class="form-grid">

                            <div class="form-group">
                                <label>Student *</label>
                                <div class="student-picker">
                                    <input type="text" id="cert_student_search" class="form-control"
                                           placeholder="Search student name or ID..." autocomplete="off" required>
                                    <input type="hidden" name="student_id" id="cert_student">
                                    <div class="student-results" id="cert_student_results"></div>
                                </div>
                                <small class="student-hint">Type a student name or Student ID, then select the correct student.</small>
                            </div>


                            <div class="form-group">
                                <label>Class *</label>

                                <select name="class_id" id="cert_class"
                                        class="form-control" required>

                                    <option value="">Select Class</option>

                                    <?php foreach ($classes as $class): ?>
                                        <option value="<?= (int)$class['class_id'] ?>">
                                            <?= h($class['class_code'] . ' - ' . $class['class_name']) ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>


                            <div class="form-group">
                                <label>Certificate Type *</label>
                                <select name="certificate_type" id="cert_type" class="form-control" required onchange="toggleCertificateFields()">
                                    <option value="">Select Type</option>
                                    <option value="SP">Sijil Penghargaan</option>
                                    <option value="SB">Sijil Bintang / Certificate of Award</option>
                                    <option value="RC">Legacy Certificate (Existing Record)</option>
                                </select>
                            </div>

                            <div class="form-group">
                                <label>Issue Date *</label>
                                <input type="date" name="issue_date" id="cert_date" class="form-control" required>
                            </div>

                            <div class="form-group full" id="certificateNameGroup">
                                <label id="cert_name_label">Programme / Class Title *</label>
                                <input type="text" name="certificate_name" id="cert_name" class="form-control" placeholder="Example: JAZRO ROBOTIC CLASS">
                            </div>

                            <div id="starCertificateFields" class="form-grid full" style="display:none;">
                                <div class="form-group">
                                    <label>Award Title *</label>
                                    <input type="text" name="award_title" id="cert_award_title" class="form-control" placeholder="Example: Innovator">
                                </div>
                                <div class="form-group">
                                    <label>Achievement Name *</label>
                                    <input type="text" name="achievement_name" id="cert_achievement" class="form-control" placeholder="Example: Student Performance Review">
                                </div>
                                <div class="form-group">
                                    <label>Level *</label>
                                    <input type="text" name="star_level" id="cert_level_star" class="form-control" placeholder="Example: Artificial Intelligence Level">
                                </div>
                                <div class="form-group">
                                    <label>Number of Stars *</label>
                                    <select name="star_count" id="cert_stars" class="form-control">
                                        <option value="">Select stars</option>
                                        <option value="1">1 Star</option><option value="2">2 Stars</option>
                                        <option value="3">3 Stars</option><option value="4">4 Stars</option><option value="5">5 Stars</option>
                                    </select>
                                </div>
                            </div>

                            <div id="appreciationCertificateFields" class="form-grid full" style="display:none;">
                                <div class="form-group">
                                    <label>Programme / Class Level *</label>
                                    <input type="text" name="appreciation_level" id="cert_level_appreciation" class="form-control" placeholder="Example: Artificial Intelligence Class">
                                </div>
                                <div class="form-group">
                                    <label>Venue / Branch *</label>
                                    <input type="text" name="venue" id="cert_venue" class="form-control" placeholder="Example: JAZRO Robotic Academy, Kerteh">
                                </div>
                            </div>

                            <div class="form-group full" id="generatedCertificateNote" style="display:none;">
                                <div class="notice success" style="margin:0;">The certificate PDF will be generated automatically from the selected JAZRO design. No PDF upload is required.</div>
                            </div>
                        </div>


                        <div class="form-actions">

                            <button type="button" class="secondary"
                                    onclick="closeForm('certificateForm')">
                                Cancel
                            </button>

                            <button type="submit" class="primary">
                                Save Certificate
                            </button>

                        </div>

                    </form>

                </div>


                <input type="search" class="search"
                       placeholder="Search student or certificate..."
                       oninput="filterTable(this, 'certificateTable')">


                <div class="table-wrap">

                    <table id="certificateTable">

                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Class</th>
                                <th>Certificate</th>
                                <th>Type</th>
                                <th>Issue Date</th>
                                <th>File</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (!$certificates): ?>
                            <tr>
                                <td colspan="7" class="empty">
                                    No certificates found.
                                </td>
                            </tr>
                        <?php endif; ?>


                        <?php foreach ($certificates as $item): ?>

                            <tr>

                                <td>
                                    <span class="name">
                                        <?= h($item['student_name']) ?>
                                    </span>
                                </td>

                                <td><?= h($item['class_code']) ?></td>

                                <td><?= h($item['certificate_name']) ?></td>

                                <td>
                                    <span class="pill">
                                        <?= h($item['certificate_type'] === 'SB' ? 'Star Certificate' : ($item['certificate_type'] === 'SP' ? 'Sijil Penghargaan' : 'Legacy')) ?>
                                    </span>
                                </td>

                                <td><?= h($item['issue_date'] ?: '-') ?></td>

                                <td>
                                    <a class="action-btn" href="certificate_print.php?id=<?= (int)$item['certificate_id'] ?>" target="_blank" rel="noopener">Preview / Print ↗</a>
                                    <?php if (!empty($item['certificate_url'])): ?>
                                        <a class="action-btn" href="<?= h($item['certificate_url']) ?>" target="_blank" rel="noopener">Old PDF ↗</a>
                                    <?php endif; ?>
                                </td>

                                <td>

                                    <div style="display:flex;gap:5px;">

                                        <button type="button" class="action-btn"
                                            onclick='editCertificate(<?= json_encode([
                                                'id' => $item['certificate_id'],
                                                'student_id' => $item['student_id'],
                                                'class_id' => $item['class_id'],
                                                'type' => $item['certificate_type'],
                                                'name' => $item['certificate_name'],
                                                'date' => $item['issue_date'],
                                                'url' => $item['certificate_url'],
                                                'award_title' => $item['award_title'],
                                                'achievement_name' => $item['achievement_name'],
                                                'level' => $item['certificate_level'],
                                                'venue' => $item['venue'],
                                                'stars' => $item['star_count']
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                                            Edit
                                        </button>


                                        <form method="POST"
                                              onsubmit="return confirm('Delete this certificate?');">

                                            <input type="hidden" name="action"
                                                   value="delete_certificate">

                                            <input type="hidden" name="certificate_id"
                                                   value="<?= (int)$item['certificate_id'] ?>">

                                            <button type="submit"
                                                    class="action-btn delete-btn">
                                                Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </section>


        <!-- =================================
             REPORT CARDS
        ================================== -->

        <section class="panel <?= $activeTab === 'reports' ? 'active' : '' ?>"
                 id="reports">

            <div class="panel-card">

                <div class="panel-heading">

                    <div>
                        <h2>Report Cards</h2>
                        <p>Manage student performance and academic results.</p>
                    </div>

                    <a class="primary" href="bulk_generate_report_cards.php" style="display:inline-flex;align-items:center;justify-content:center;padding:12px 18px;border-radius:10px;text-decoration:none;">
                        Generate Report Cards
                    </a>

                </div>


                <!-- REPORT FORM -->
                <div class="form-card" id="reportForm">

                    <h3 id="reportFormTitle">Edit Report Card</h3>

                    <form method="POST">

                        <input type="hidden" name="action" value="save_report">
                        <input type="hidden" name="reportcard_id" id="report_id">

                        <div class="form-grid">

                            <div class="form-group">
                                <label>Student *</label>
                                <div class="student-picker">
                                    <input type="text" id="report_student_search" class="form-control"
                                           placeholder="Search student name or ID..." autocomplete="off" required>
                                    <input type="hidden" name="student_id" id="report_student">
                                    <div class="student-results" id="report_student_results"></div>
                                </div>
                                <small class="student-hint">Type a student name or Student ID, then select the correct student.</small>
                            </div>


                            <div class="form-group">
                                <label>Class *</label>

                                <select name="class_id" id="report_class"
                                        class="form-control" required>

                                    <option value="">Select Class</option>

                                    <?php foreach ($classes as $class): ?>
                                        <option value="<?= (int)$class['class_id'] ?>">
                                            <?= h($class['class_code'] . ' - ' . $class['class_name']) ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>


                            <div class="form-group" id="report_stage_group">
                                <label>Stage *</label>
                                <select id="report_stage" class="form-control" required>
                                    <option value="">Select Stage</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Stage Level *</label>
                                <select id="report_stage_level" class="form-control" required disabled>
                                    <option value="">Select Stage Level</option>
                                </select>
                            </div>
                            <div class="form-group" id="report_module_group">
                                <label>Module *</label>
                                <select id="report_curriculum_module" class="form-control" required disabled>
                                    <option value="">Select Module</option>
                                </select>
                            </div>
                            <div class="form-group" id="report_submodule_group">
                                <label>Sub-module / Programme *</label>
                                <select id="report_submodule" class="form-control" required disabled>
                                    <option value="">Select Sub-module</option>
                                </select>
                                <input type="hidden" name="report_level" id="report_term" value="">
                                <small class="student-hint">Options are loaded from the Learning Materials curriculum.</small>
                            </div>
                            <div class="form-group">
                                <label>Academic Year *</label>
                                <input type="number" name="academic_year" id="report_year" class="form-control" min="2000" max="2100" value="<?= date('Y') ?>" required>
                            </div>
                            <div class="form-group">
                                <label>Class Attendance (%) *</label>
                                <input type="number" name="attendance_score" id="report_attendance" class="form-control" min="0" max="100" step="0.01" value="0" required>
                                <small id="report_auto_status" class="student-hint">Attendance and class topics will load automatically after selecting a student, class and year.</small>
                            </div>
                            <div class="form-group">
                                <label>Report Date *</label>
                                <input type="date" name="report_date" id="report_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="form-group full report-items-block">
                                <div class="report-section-title"><div><strong>Class Topics & Achievement</strong><small>Add the topics covered and rate each one from 1 to 5 stars.</small></div><button type="button" class="secondary" onclick="addReportRow('topicRows','topic')">+ Add Topic</button></div>
                                <div id="topicRows" class="report-dynamic-rows"></div>
                            </div>
                            <div class="form-group full report-items-block">
                                <div class="report-section-title"><div><strong>Soft Skills Assessment</strong><small>Rate each soft skill from 1 to 5 stars.</small></div><button type="button" class="secondary" onclick="addReportRow('softRows','soft')">+ Add Skill</button></div>
                                <div id="softRows" class="report-dynamic-rows"></div>
                            </div>
                            <div class="form-group">
                                <label>Portal Assessment (%) *</label>
                                <input type="number" name="portal_assessment_score" id="report_assessment" class="form-control" min="0" max="100" step="0.01" value="0" required>
                            </div>
                            <div class="form-group">
                                <label>Skills in Class (calculated)</label>
                                <input type="text" id="report_skills_display" class="form-control calculated-field" value="0%" readonly>
                            </div>
                            <div class="form-group">
                                <label>Soft Skills (calculated)</label>
                                <input type="text" id="report_softskills_display" class="form-control calculated-field" value="0%" readonly>
                            </div>
                            <div class="form-group">
                                <label>Overall Score (10% + 30% + 10% + 50%)</label>
                                <input type="text" id="report_overall" class="form-control calculated-field" value="0.00%" readonly>
                            </div>
                            <div class="form-group">
                                <label>Grade (automatic)</label>
                                <input type="text" id="report_grade" class="form-control calculated-field" value="D" readonly>
                            </div>
                            <div class="form-group full">
                                <label>Teacher's Comment</label>
                                <textarea name="comment" id="report_comment" class="form-control" placeholder="Enter teacher's comment..."></textarea>
                            </div>

                        </div>


                        <div class="form-actions">

                            <button type="button" class="secondary"
                                    onclick="closeForm('reportForm')">
                                Cancel
                            </button>

                            <button type="submit" class="primary">
                                Save Report Card
                            </button>

                        </div>

                    </form>

                </div>


                <div class="report-list-tools" style="display:flex;flex-wrap:wrap;align-items:end;gap:12px;margin:18px 0 14px;">
                    <div style="flex:1 1 280px;min-width:220px;">
                        <label for="reportClassFilter" style="display:block;margin:0 0 7px;font-size:12px;font-weight:700;color:#526783;">Filter by Class</label>
                        <select id="reportClassFilter" class="search" style="width:100%;margin:0;min-height:46px;" onchange="setReportClassFilter(this.value)">
                            <option value="all">All Classes</option>
                            <?php foreach ($reportClasses as $classOption): ?>
                                <option value="<?= (int)$classOption['class_id'] ?>"><?= h($classOption['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div style="flex:1 1 280px;min-width:220px;">
                        <label for="reportSearchInput" style="display:block;margin:0 0 7px;font-size:12px;font-weight:700;color:#526783;">Search</label>
                        <input id="reportSearchInput" type="search" class="search" style="width:100%;margin:0;min-height:46px;"
                               placeholder="Search student or class..." oninput="applyReportTableFilters()">
                    </div>
                    <button type="button" class="primary" onclick="printSelectedReportCards()" style="white-space:nowrap;min-height:46px;">
                        Print Selected (<span id="selectedReportCount">0</span>)
                    </button>
                    <button type="button" class="primary" id="saveSelectedReportsBtn" onclick="saveSelectedReportCards()" style="white-space:nowrap;min-height:46px;background:#16845b;">
                        Save Selected PDFs (<span id="selectedSaveCount">0</span>)
                    </button>
                </div>

                <div class="table-wrap">

                    <table id="reportTable">

                        <thead>
                            <tr>
                                <th class="report-select-cell"><input type="checkbox" id="selectAllReportCards" title="Select all visible report cards" onchange="toggleAllVisibleReportCards(this)"></th>
                                <th>Student</th>
                                <th>Class</th>
                                <th>Level / Year</th>
                                <th>Attendance</th>
                                <th>Skills</th>
                                <th>Soft Skills</th>
                                <th>Assessment</th>
                                <th>Overall</th>
                                <th>Grade</th>
                                <th>Publication</th>
                                <th>Action</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (!$reports): ?>
                            <tr>
                                <td colspan="12" class="empty">
                                    No report cards found.
                                </td>
                            </tr>
                        <?php endif; ?>


                        <?php $lastReportClass = null; ?>
                        <?php foreach ($reports as $item): ?>

                            <?php if ($lastReportClass !== (string)$item['class_id']): ?>
                                <tr class="report-class-group" data-class-header="<?= (int)$item['class_id'] ?>">
                                    <td colspan="12" style="background:#eef4ff;color:#1e3a5f;font-weight:700;padding:12px 18px;border-top:1px solid #dbe7fb;">
                                        Class: <?= h($item['class_code'] . ' - ' . $item['class_name']) ?>
                                    </td>
                                </tr>
                                <?php $lastReportClass = (string)$item['class_id']; ?>
                            <?php endif; ?>

                            <tr data-class-group="<?= (int)$item['class_id'] ?>">

                                <td class="report-select-cell">
                                    <input type="checkbox" class="report-card-select" value="<?= (int)$item['reportcard_id'] ?>" aria-label="Select report card for <?= h($item['student_name']) ?>" onchange="updateSelectedReportCount()">
                                </td>
                                <td>
                                    <span class="name">
                                        <?= h($item['student_name']) ?>
                                    </span>
                                </td>

                                <td><?= h($item['class_code']) ?></td>

                                <td>
                                    <?= h($item['academic_term'] ?: '-') ?>
                                    <span class="subtext">
                                        <?= h($item['academic_year']) ?>
                                    </span>
                                </td>

                                <td><?= h($item['attendance_score']) ?>%</td>
                                <td><?= h($item['skills_score']) ?>%</td>
                                <td><?= h($item['softskills_score']) ?>%</td>
                                <td><?= h($item['portal_assessment_score']) ?>%</td>

                                <td>
                                    <strong><?= h($item['overall_score']) ?>%</strong>
                                </td>

                                <td>
                                    <span class="pill">
                                        <?= h($item['grade'] ?: '-') ?>
                                    </span>
                                </td>

                                <td>
                                    <?php $pubStatus = strtoupper((string)($item['publication_status'] ?? 'DRAFT')); ?>
                                    <span class="pill" style="<?= $pubStatus === 'PUBLISHED' ? 'background:#e7f8ef;color:#167348;' : 'background:#fff5df;color:#9a6500;' ?>">
                                        <?= h($pubStatus) ?>
                                    </span>
                                </td>

                                <td class="report-action-cell">

                                    <div class="report-action-buttons">
                                        <form method="POST" onsubmit="return confirm('<?= $pubStatus === 'PUBLISHED' ? 'Move this report card back to Draft? The parent will no longer see it.' : 'Publish this report card? The parent will be able to view it.' ?>');">
                                            <input type="hidden" name="action" value="publish_report">
                                            <input type="hidden" name="reportcard_id" value="<?= (int)$item['reportcard_id'] ?>">
                                            <input type="hidden" name="publication_status" value="<?= $pubStatus === 'PUBLISHED' ? 'DRAFT' : 'PUBLISHED' ?>">
                                            <button type="submit" class="action-btn" style="<?= $pubStatus === 'PUBLISHED' ? 'background:#fff5df;color:#9a6500;' : 'background:#e7f8ef;color:#167348;' ?>">
                                                <?= $pubStatus === 'PUBLISHED' ? 'Unpublish' : 'Publish' ?>
                                            </button>
                                        </form>

                                        <a class="action-btn" href="report_card_print.php?id=<?= (int)$item['reportcard_id'] ?>" target="_blank" rel="noopener">View / Save PDF</a>
                                        <button type="button" class="action-btn"
                                            onclick='editReport(<?= json_encode([
                                                'id' => $item['reportcard_id'],
                                                'student_id' => $item['student_id'],
                                                'class_id' => $item['class_id'],
                                                'term' => $item['academic_term'],
                                                'year' => $item['academic_year'],
                                                'attendance' => $item['attendance_score'],
                                                'skills' => $item['skills_score'],
                                                'softskills' => $item['softskills_score'],
                                                'assessment' => $item['portal_assessment_score'],
                                                'overall' => $item['overall_score'],
                                                'grade' => $item['grade'],
                                                'date' => $item['report_date'],
                                                'comment' => $item['comment'],
                                                'topics' => $reportItemsById[(string)$item['reportcard_id']]['topics'] ?? [],
                                                'soft' => $reportItemsById[(string)$item['reportcard_id']]['soft'] ?? []
                                            ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP) ?>)'>
                                            Edit
                                        </button>


                                        <form method="POST"
                                              onsubmit="return confirm('Delete this report card?');">

                                            <input type="hidden" name="action"
                                                   value="delete_report">

                                            <input type="hidden" name="reportcard_id"
                                                   value="<?= (int)$item['reportcard_id'] ?>">

                                            <button type="submit"
                                                    class="action-btn delete-btn">
                                                Delete
                                            </button>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </section>

    </section>

</main>



<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script>

const studentDirectory = <?= json_encode(array_map(function($student) {
    return ['id' => (int)$student['student_id'], 'name' => $student['student_name']];
}, $students), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const studentClassMap = <?= json_encode($studentClassMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;

function setupStudentPicker(prefix) {
    const search = document.getElementById(prefix + '_student_search');
    const hidden = document.getElementById(prefix + '_student');
    const results = document.getElementById(prefix + '_student_results');
    const classSelect = document.getElementById(prefix + '_class');
    if (!search || !hidden || !results || !classSelect) return;

    search.addEventListener('input', () => {
        hidden.value = '';
        filterStudentClasses(prefix, '', '');
        const term = search.value.trim().toLowerCase();
        results.innerHTML = '';
        if (!term) { results.classList.remove('show'); return; }

        const matches = studentDirectory.filter(student =>
            String(student.name).toLowerCase().includes(term) || String(student.id).includes(term)
        ).slice(0, 12);

        if (!matches.length) {
            results.innerHTML = '<div class="student-no-result">No matching student found.</div>';
        } else {
            matches.forEach(student => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'student-result';
                const name = document.createElement('strong');
                name.textContent = student.name;
                const id = document.createElement('small');
                id.textContent = 'Student ID: ' + student.id;
                button.append(name, id);
                button.addEventListener('click', () => {
                    hidden.value = student.id;
                    search.value = student.name + ' (ID: ' + student.id + ')';
                    results.classList.remove('show');
                    filterStudentClasses(prefix, student.id, '');
                    if (prefix === 'report') loadReportAutoData();
                });
                results.appendChild(button);
            });
        }
        results.classList.add('show');
    });

    search.addEventListener('focus', () => {
        if (search.value.trim() && !hidden.value) search.dispatchEvent(new Event('input'));
    });
    document.addEventListener('click', event => {
        if (!search.parentElement.contains(event.target)) results.classList.remove('show');
    });
}

function filterStudentClasses(prefix, studentId, selectedClassId) {
    const select = document.getElementById(prefix + '_class');
    if (!select) return;
    const previous = String(selectedClassId || select.value || '');
    const classes = studentClassMap[String(studentId)] || [];
    select.innerHTML = '<option value="">Select Class</option>';

    classes.forEach(item => {
        const option = document.createElement('option');
        option.value = item.class_id;
        option.textContent = item.label;
        select.appendChild(option);
    });

    // Keep an existing historical class selectable when editing an older record.
    if (previous && !classes.some(item => String(item.class_id) === previous)) {
        const oldOption = document.createElement('option');
        oldOption.value = previous;
        oldOption.textContent = 'Previously selected class';
        select.appendChild(oldOption);
    }
    if (previous) select.value = previous;
}

function setStudentPicker(prefix, studentId, classId) {
    const student = studentDirectory.find(item => String(item.id) === String(studentId));
    document.getElementById(prefix + '_student').value = student ? student.id : '';
    document.getElementById(prefix + '_student_search').value = student
        ? student.name + ' (ID: ' + student.id + ')' : '';
    filterStudentClasses(prefix, studentId, classId);
}

setupStudentPicker('cert');
setupStudentPicker('report');
filterStudentClasses('cert', '', '');
filterStudentClasses('report', '', '');

const reportCurriculumOptions = <?= json_encode($curriculumOptions, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
const curriculumStage = document.getElementById('report_stage');
const curriculumStageLevel = document.getElementById('report_stage_level');
const curriculumModule = document.getElementById('report_curriculum_module');
const curriculumSubmodule = document.getElementById('report_submodule');
const reportTerm = document.getElementById('report_term');

function fillCurriculumSelect(select, placeholder, values) {
    if (!select) return;
    select.innerHTML = `<option value="">${placeholder}</option>`;
    [...new Set(values)].forEach(value => {
        const option = document.createElement('option');
        option.value = value;
        option.textContent = value;
        select.appendChild(option);
    });
    select.disabled = values.length === 0;
}

function updateCurriculumDropdowns(changedLevel = false) {
    const stage = curriculumStage?.value || '';
    const stageLevel = curriculumStageLevel?.value || '';
    const moduleName = curriculumModule?.value || '';

    if (changedLevel) {
        fillCurriculumSelect(curriculumModule, 'Select Module', []);
        fillCurriculumSelect(curriculumSubmodule, 'Select Sub-module', []);
        if (reportTerm) reportTerm.value = '';
    }

    if (!stage) {
        fillCurriculumSelect(curriculumStageLevel, 'Select Stage Level', []);
        fillCurriculumSelect(curriculumModule, 'Select Module', []);
        fillCurriculumSelect(curriculumSubmodule, 'Select Sub-module', []);
        return;
    }

    const stageRows = reportCurriculumOptions.filter(row => row.stage === stage);
    fillCurriculumSelect(curriculumStageLevel, 'Select Stage Level', stageRows.map(row => row.stage_level));
    if (stageLevel) curriculumStageLevel.value = stageLevel;

    const levelRows = stageRows.filter(row => row.stage_level === stageLevel);
    fillCurriculumSelect(curriculumModule, 'Select Module', levelRows.map(row => row.module));
    if (moduleName) curriculumModule.value = moduleName;

    const moduleRows = levelRows.filter(row => row.module === moduleName);
    const isS2L2DroneCoding = /^Stage\s*2$/i.test(stage) && /^Level\s*2$/i.test(stageLevel) && /DRONE\s*CODING/i.test(moduleName);
    if (isS2L2DroneCoding) {
        const current = curriculumSubmodule?.value || '';
        fillCurriculumSelect(curriculumSubmodule, 'Select Drone Coding Class', ['Drone Pilot Class', 'Drone Surveyor Class', 'Drone Cargo Class']);
        if (current) curriculumSubmodule.value = current;
    } else {
        fillCurriculumSelect(curriculumSubmodule, 'Select Sub-module', moduleRows.map(row => row.submodule));
    }

    const submodule = curriculumSubmodule?.value || '';
    if (reportTerm) reportTerm.value = submodule;
}

curriculumStage?.addEventListener('change', () => {
    const moduleGroup = document.getElementById('report_module_group');
    const submoduleGroup = document.getElementById('report_submodule_group');
    if (moduleGroup) moduleGroup.style.display = '';
    if (submoduleGroup) submoduleGroup.style.display = '';
    fillCurriculumSelect(curriculumStageLevel, 'Select Stage Level', []);
    fillCurriculumSelect(curriculumModule, 'Select Module', []);
    fillCurriculumSelect(curriculumSubmodule, 'Select Sub-module', []);
    reportTerm.value = '';
    const rows = reportCurriculumOptions.filter(row => row.stage === curriculumStage.value);
    fillCurriculumSelect(curriculumStageLevel, 'Select Stage Level', rows.map(row => row.stage_level));
    updateStage1Level3Mode();
    loadReportAutoData();
});
function isOnlineSelected() { return /^Online$/i.test((curriculumStage?.value || '').trim()); }
function isOnlineLevelSelected() { return isOnlineSelected() && /^Level\s*[1-5]$/i.test((curriculumStageLevel?.value || '').trim()); }
function isStage1Level3Selected() {
    return /^Stage\s*1$/i.test((curriculumStage?.value || '').trim())
        && /^Level\s*3$/i.test((curriculumStageLevel?.value || '').trim());
}
function isStage2Level1Selected() {
    return /^Stage\s*2$/i.test((curriculumStage?.value || '').trim())
        && /^Level\s*1$/i.test((curriculumStageLevel?.value || '').trim());
}
function isStage2Level3Selected() {
    return /^Stage\s*2$/i.test((curriculumStage?.value || '').trim())
        && /^Level\s*3$/i.test((curriculumStageLevel?.value || '').trim());
}

function updateStage1Level3Mode() {
    const stage1Combined = isStage1Level3Selected();
    const stage2Level1Combined = isStage2Level1Selected();
    const stage2Level3Combined = isStage2Level3Selected();
    const combined = stage1Combined || stage2Level1Combined || stage2Level3Combined;
    const isS2L2DroneCoding = /^Stage\s*2$/i.test((curriculumStage?.value || '').trim()) && /^Level\s*2$/i.test((curriculumStageLevel?.value || '').trim()) && /DRONE\s*CODING/i.test(curriculumModule?.value || '');
    const moduleGroup = document.getElementById('report_module_group');
    const submoduleGroup = document.getElementById('report_submodule_group');

    if (moduleGroup) moduleGroup.style.display = combined ? 'none' : '';
    if (submoduleGroup) submoduleGroup.style.display = combined ? 'none' : '';

    // Hidden required selects can still block form submission. Disable them
    // and remove required while S1L3 is selected; restore for other levels.
    if (curriculumModule) {
        curriculumModule.required = !combined;
        curriculumModule.disabled = combined;
    }
    if (curriculumSubmodule) {
        curriculumSubmodule.required = !combined;
        curriculumSubmodule.disabled = combined;
    }

    if (combined) {
        fillCurriculumSelect(curriculumModule, 'Select Module', []);
        fillCurriculumSelect(curriculumSubmodule, 'Select Sub-module', []);
        if (reportTerm) reportTerm.value = stage1Combined ? 'STAGE 1 LEVEL 3' : (stage2Level1Combined ? 'STAGE 2 LEVEL 1' : 'STAGE 2 LEVEL 3');
    } else if (reportTerm && /^(STAGE 1 LEVEL 3|STAGE 2 LEVEL 1|STAGE 2 LEVEL 3)$/i.test(reportTerm.value)) {
        reportTerm.value = curriculumSubmodule?.value || '';
    } else if (isS2L2DroneCoding && reportTerm) {
        reportTerm.value = curriculumSubmodule?.value || '';
    }
}

curriculumStageLevel?.addEventListener('change', () => {
    if (isOnlineLevelSelected()) {
        const mg=document.getElementById('report_module_group'), sg=document.getElementById('report_submodule_group');
        if(mg) mg.style.display='none'; if(sg) sg.style.display='none';
        if(curriculumModule){curriculumModule.required=false;curriculumModule.disabled=true;}
        if(curriculumSubmodule){curriculumSubmodule.required=false;curriculumSubmodule.disabled=true;}
        fillCurriculumSelect(curriculumModule,'Not required',[]); fillCurriculumSelect(curriculumSubmodule,'Not required',[]);
        reportTerm.value='ONLINE '+curriculumStageLevel.value.toUpperCase();
        loadReportAutoData(); return;
    }
    const mg=document.getElementById('report_module_group'), sg=document.getElementById('report_submodule_group');
    if(mg) mg.style.display=''; if(sg) sg.style.display='';
    const rows = reportCurriculumOptions.filter(row => row.stage === curriculumStage.value && row.stage_level === curriculumStageLevel.value);
    fillCurriculumSelect(curriculumModule, 'Select Module', rows.map(row => row.module));
    fillCurriculumSelect(curriculumSubmodule, 'Select Sub-module', []);
    reportTerm.value = '';
    updateStage1Level3Mode();
    loadReportAutoData();
});
curriculumModule?.addEventListener('change', () => {
    const rows = reportCurriculumOptions.filter(row => row.stage === curriculumStage.value && row.stage_level === curriculumStageLevel.value && row.module === curriculumModule.value);
    const isS2L2DroneCoding = /^Stage\s*2$/i.test((curriculumStage?.value || '').trim()) && /^Level\s*2$/i.test((curriculumStageLevel?.value || '').trim()) && /DRONE\s*CODING/i.test(curriculumModule.value || '');
    if (isS2L2DroneCoding) {
        fillCurriculumSelect(curriculumSubmodule, 'Select Drone Coding Class', ['Drone Pilot Class', 'Drone Surveyor Class', 'Drone Cargo Class']);
    } else {
        fillCurriculumSelect(curriculumSubmodule, 'Select Sub-module', rows.map(row => row.submodule));
    }
    reportTerm.value = '';
    loadReportAutoData();
});
curriculumSubmodule?.addEventListener('change', () => {
    reportTerm.value = curriculumSubmodule.value;
    loadReportAutoData();
});

if (curriculumStage) {
    fillCurriculumSelect(curriculumStage, 'Select Stage', reportCurriculumOptions.filter(row => !/^Online$/i.test(row.stage)).map(row => row.stage));
}

let reportAutoFillRequest = null;
async function loadReportAutoData() {
    const studentId = document.getElementById('report_student')?.value || '';
    const classId = document.getElementById('report_class')?.value || '';
    const year = document.getElementById('report_year')?.value || '';
    const level = document.getElementById('report_term')?.value.trim() || '';
    const status = document.getElementById('report_auto_status');
    const topicContainer = document.getElementById('topicRows');
    if (!studentId || !classId || !year || !level) {
        if (topicContainer) topicContainer.innerHTML = '';
        if (status) status.textContent = 'Select Stage and Stage Level. Stage 1 Level 3 and Stage 2 Level 3 load combined topics automatically. Stage 2 Level 2 Drone Coding requires choosing Drone Pilot, Drone Surveyor or Drone Cargo Class.';
        return;
    }

    if (reportAutoFillRequest) reportAutoFillRequest.abort();
    reportAutoFillRequest = new AbortController();
    if (status) status.textContent = 'Loading attendance and class topics...';

    try {
        const body = new FormData();
        body.append('action', 'fetch_report_data');
        body.append('student_id', studentId);
        body.append('class_id', classId);
        body.append('academic_year', year);
        body.append('level', level);
        body.append('module', curriculumModule?.value || '');
        body.append('stage', curriculumStage?.value || '');
        body.append('stage_level', curriculumStageLevel?.value || '');
        const response = await fetch(window.location.href.split('#')[0], {
            method: 'POST', body, signal: reportAutoFillRequest.signal,
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        const data = await response.json();
        if (!response.ok || !data.success) throw new Error(data.message || 'Unable to load report data.');

        document.getElementById('report_attendance').value = Number(data.attendance || 0).toFixed(2);
        const topicContainer = document.getElementById('topicRows');
        topicContainer.innerHTML = '';
        if (Array.isArray(data.topics) && data.topics.length) {
            data.topics.forEach(topic => addReportRow('topicRows', 'topic', topic, 5));
        } else {
            addReportRow('topicRows', 'topic');
        }
        calculateReportScore();
        if (status) {
            status.textContent = data.message || `Auto-filled: ${data.present_count} Present, ${data.absent_count} Absent, ${data.topics.length} class topic(s). Please review the ratings.`;
        }
    } catch (error) {
        if (error.name !== 'AbortError' && status) status.textContent = error.message || 'Unable to load report data.';
    }
}

function isJtcOnlineClass(select) {
    const label = select?.options?.[select.selectedIndex]?.text || '';
    return /\bJTC\s*G\s*(14|15|16)\b/i.test(label) || (/\bG\s*(14|15|16)\b/i.test(label) && /BAU\s+VIRTUAL/i.test(label));
}
function setupOnlineClassMode() {
    const classSelect = document.getElementById('report_class');
    const online = isJtcOnlineClass(classSelect);
    const stageGroup = document.getElementById('report_stage_group');
    if (stageGroup) stageGroup.style.display = online ? 'none' : '';
    const levelLabel = curriculumStageLevel?.closest('.form-group')?.querySelector('label');
    if (levelLabel) levelLabel.textContent = online ? 'Level *' : 'Stage Level *';
    if (online) {
        curriculumStage.value = 'Online';
        fillCurriculumSelect(curriculumStageLevel, 'Select Level', ['Level 1','Level 2','Level 3','Level 4','Level 5']);
        if (curriculumModule) { curriculumModule.value=''; curriculumModule.required=false; curriculumModule.disabled=true; }
        if (curriculumSubmodule) { curriculumSubmodule.value=''; curriculumSubmodule.required=false; curriculumSubmodule.disabled=true; }
        document.getElementById('report_module_group').style.display='none';
        document.getElementById('report_submodule_group').style.display='none';
        reportTerm.value = curriculumStageLevel.value ? 'ONLINE '+curriculumStageLevel.value.toUpperCase() : '';
    } else {
        // Physical/non-JTC classes must only see the regular Stage 1–3 choices.
        fillCurriculumSelect(curriculumStage, 'Select Stage', reportCurriculumOptions.filter(row => !/^Online$/i.test(row.stage)).map(row => row.stage));
        curriculumStage.value = '';
        fillCurriculumSelect(curriculumStageLevel, 'Select Stage Level', []);
        document.getElementById('report_module_group').style.display='';
        document.getElementById('report_submodule_group').style.display='';
        if (curriculumModule) { curriculumModule.required=true; curriculumModule.disabled=true; }
        if (curriculumSubmodule) { curriculumSubmodule.required=true; curriculumSubmodule.disabled=true; }
        reportTerm.value='';
    }
    loadReportAutoData();
}
curriculumStageLevel?.addEventListener('change', () => {
    if (isOnlineSelected()) {
        reportTerm.value = curriculumStageLevel.value ? 'ONLINE '+curriculumStageLevel.value.toUpperCase() : '';
        loadReportAutoData();
    }
});
document.getElementById('report_class')?.addEventListener('change', setupOnlineClassMode);
// Apply Online Class mode immediately when the page loads with a preselected class.
setupOnlineClassMode();
document.getElementById('report_year')?.addEventListener('change', loadReportAutoData);
// The hidden report_term is updated by the Sub-module dropdown.

/* MOBILE SIDEBAR */

const sidebar = document.getElementById('sidebar');
const backdrop = document.getElementById('backdrop');
const mobileMenu = document.getElementById('mobileMenu');

mobileMenu.addEventListener('click', function () {
    sidebar.classList.add('open');
    backdrop.classList.add('show');
});

backdrop.addEventListener('click', function () {
    sidebar.classList.remove('open');
    backdrop.classList.remove('show');
});


/* TAB SWITCHING */

function switchTab(tabName, button) {

    document.querySelectorAll('.tab').forEach(tab => {
        tab.classList.remove('active');
    });

    document.querySelectorAll('.panel').forEach(panel => {
        panel.classList.remove('active');
    });

    button.classList.add('active');
    document.getElementById(tabName).classList.add('active');

    const url = new URL(window.location.href);
    url.searchParams.set('tab', tabName);

    window.history.replaceState({}, '', url);
}


/* FORM HELPERS */

function closeForm(formId) {
    document.getElementById(formId).classList.remove('show');
}


function toggleCertificateFields() {
    const type = document.getElementById('cert_type').value;
    const star = document.getElementById('starCertificateFields');
    const appreciation = document.getElementById('appreciationCertificateFields');
    const note = document.getElementById('generatedCertificateNote');
    const nameGroup = document.getElementById('certificateNameGroup');
    const nameLabel = document.getElementById('cert_name_label');
    const nameInput = document.getElementById('cert_name');

    star.style.display = type === 'SB' ? 'grid' : 'none';
    appreciation.style.display = type === 'SP' ? 'grid' : 'none';
    note.style.display = ['SB','SP'].includes(type) ? 'block' : 'none';

    // Programme title is only entered for Sijil Penghargaan.
    nameGroup.style.display = type === 'SP' ? 'flex' : 'none';
    nameLabel.textContent = 'Programme / Class Title *';
    nameInput.placeholder = 'Example: JAZRO ROBOTIC CLASS';
    nameInput.required = type === 'SP';

    document.getElementById('cert_award_title').required = type === 'SB';
    document.getElementById('cert_achievement').required = type === 'SB';
    document.getElementById('cert_level_star').required = type === 'SB';
    document.getElementById('cert_stars').required = type === 'SB';
    document.getElementById('cert_level_appreciation').required = type === 'SP';
    document.getElementById('cert_venue').required = type === 'SP';
}

function openCertificateForm() {

    const form = document.getElementById('certificateForm');

    form.classList.add('show');

    document.getElementById('certificateFormTitle').textContent =
        'Add New Certificate';

    document.getElementById('certificate_id').value = '';
    document.getElementById('cert_student').value = '';
    document.getElementById('cert_student_search').value = '';
    filterStudentClasses('cert', '', '');
    document.getElementById('cert_class').value = '';
    document.getElementById('cert_type').value = '';
    document.getElementById('cert_name').value = '';
    document.getElementById('cert_date').value = '';
    ['cert_award_title','cert_achievement','cert_level_star','cert_level_appreciation','cert_venue','cert_stars'].forEach(id => { const el=document.getElementById(id); if(el) el.value=''; });
    toggleCertificateFields();

    form.scrollIntoView({
        behavior:'smooth',
        block:'start'
    });
}


function openReportForm() {
    // New report cards are created through the unified Generate Report Cards page.
    window.location.href = 'bulk_generate_report_cards.php';
}


/* EDIT CERTIFICATE */

function editCertificate(data) {

    const form = document.getElementById('certificateForm');

    form.classList.add('show');

    document.getElementById('certificateFormTitle').textContent =
        'Edit Certificate';

    document.getElementById('certificate_id').value = data.id;
    setStudentPicker('cert', data.student_id, data.class_id);
    document.getElementById('cert_type').value = data.type;
    document.getElementById('cert_name').value = data.name;
    document.getElementById('cert_date').value = data.date || '';
    document.getElementById('cert_award_title').value = data.award_title || '';
    document.getElementById('cert_achievement').value = data.achievement_name || '';
    document.getElementById('cert_level_star').value = data.level || '';
    document.getElementById('cert_level_appreciation').value = data.level || '';
    document.getElementById('cert_venue').value = data.venue || '';
    document.getElementById('cert_stars').value = data.stars || '';
    toggleCertificateFields();

    form.scrollIntoView({
        behavior:'smooth',
        block:'start'
    });
}


/* EDIT REPORT CARD */

function editReport(data) {

    document.querySelectorAll('.tab').forEach(tab => {
        tab.classList.remove('active');
    });

    document.querySelectorAll('.panel').forEach(panel => {
        panel.classList.remove('active');
    });

    document.querySelectorAll('.tab')[1].classList.add('active');
    document.getElementById('reports').classList.add('active');

    const form = document.getElementById('reportForm');

    form.classList.add('show');

    document.getElementById('reportFormTitle').textContent =
        'Edit Report Card';

    document.getElementById('report_id').value = data.id;
    setStudentPicker('report', data.student_id, data.class_id);
    document.getElementById('report_term').value = data.term || '';
    const savedCurriculum = reportCurriculumOptions.find(row => row.submodule === (data.term || ''));
    if (savedCurriculum) {
        curriculumStage.value = savedCurriculum.stage;
        const stageRows = reportCurriculumOptions.filter(row => row.stage === savedCurriculum.stage);
        fillCurriculumSelect(curriculumStageLevel, 'Select Stage Level', stageRows.map(row => row.stage_level));
        curriculumStageLevel.value = savedCurriculum.stage_level;
        const levelRows = stageRows.filter(row => row.stage_level === savedCurriculum.stage_level);
        fillCurriculumSelect(curriculumModule, 'Select Module', levelRows.map(row => row.module));
        curriculumModule.value = savedCurriculum.module;
        const moduleRows = levelRows.filter(row => row.module === savedCurriculum.module);
        fillCurriculumSelect(curriculumSubmodule, 'Select Sub-module', moduleRows.map(row => row.submodule));
        curriculumSubmodule.value = savedCurriculum.submodule;
    }
    document.getElementById('report_year').value = data.year;

    document.getElementById('report_attendance').value = data.attendance ?? 0;
    document.getElementById('report_assessment').value = data.assessment ?? 0;
    document.getElementById('topicRows').innerHTML = '';
    document.getElementById('softRows').innerHTML = '';
    (data.topics || []).length ? data.topics.forEach(item => addReportRow('topicRows','topic',item.name,item.score)) : addReportRow('topicRows','topic');
    (data.soft || []).length ? data.soft.forEach(item => addReportRow('softRows','soft',item.name,item.score)) : addReportRow('softRows','soft','Ability to develop teamwork skills with other students.',5);
    calculateReportScore();
    document.getElementById('report_date').value = data.date || '';
    document.getElementById('report_comment').value = data.comment || '';

    form.scrollIntoView({
        behavior:'smooth',
        block:'start'
    });
}


/* REPORT CARD TOPIC / SOFT-SKILL ROWS AND AUTOMATIC WEIGHTAGE */
function addReportRow(containerId, type, name = '', score = 5) {
    const container = document.getElementById(containerId);
    const row = document.createElement('div');
    row.className = 'report-dynamic-row';
    const nameField = type === 'topic' ? 'topic_name[]' : 'soft_skill_name[]';
    const scoreField = type === 'topic' ? 'topic_score[]' : 'soft_skill_score[]';
    row.innerHTML = `<input class="form-control report-item-name" name="${nameField}" placeholder="${type === 'topic' ? 'Topic name' : 'Soft skill description'}" value="${escapeHtml(name)}" required><select class="form-control report-item-score" name="${scoreField}" aria-label="Achievement rating">${[1,2,3,4,5].map(n=>`<option value="${n}" ${Number(score)===n?'selected':''}>${'★'.repeat(n)} (${n}/5)</option>`).join('')}</select><button type="button" class="remove-report-row" aria-label="Remove row" onclick="this.parentElement.remove();calculateReportScore();">×</button>`;
    row.querySelector('.report-item-score').addEventListener('change', calculateReportScore);
    row.querySelector('.report-item-name').addEventListener('input', calculateReportScore);
    container.appendChild(row);
    calculateReportScore();
}
function escapeHtml(value) { return String(value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c])); }
function averageRating(containerId) {
    const scores = [...document.querySelectorAll(`#${containerId} .report-item-score`)].map(el=>Number(el.value)).filter(Boolean);
    return scores.length ? scores.reduce((a,b)=>a+b,0)/scores.length/5*100 : 0;
}
function calculateReportScore() {
    const attendance = Number(document.getElementById('report_attendance')?.value || 0);
    const assessment = Number(document.getElementById('report_assessment')?.value || 0);
    const skills = averageRating('topicRows');
    const soft = averageRating('softRows');
    const overall = attendance*.10 + skills*.30 + soft*.10 + assessment*.50;
    const grade = overall >= 80 ? 'A' : overall >= 60 ? 'B' : overall >= 30 ? 'C' : 'D';
    document.getElementById('report_skills_display').value = skills.toFixed(2)+'%';
    document.getElementById('report_softskills_display').value = soft.toFixed(2)+'%';
    document.getElementById('report_overall').value = overall.toFixed(2)+'%';
    document.getElementById('report_grade').value = grade;
}
document.getElementById('report_attendance')?.addEventListener('input', calculateReportScore);
document.getElementById('report_assessment')?.addEventListener('input', calculateReportScore);
updateSelectedReportCount();

/* REPORT CARD CLASS FILTER + MULTI-PRINT */
let activeReportClassFilter = 'all';
function setReportClassFilter(classId) {
    activeReportClassFilter = String(classId || 'all');
    applyReportTableFilters();
}
function applyReportTableFilters() {
    const table = document.getElementById('reportTable');
    if (!table) return;
    const search = (document.getElementById('reportSearchInput')?.value || '').toLowerCase();
    const rows = Array.from(table.querySelectorAll('tbody tr'));
    rows.filter(row => row.hasAttribute('data-class-group')).forEach(row => {
        const classId = String(row.getAttribute('data-class-group'));
        const classMatch = activeReportClassFilter === 'all' || classId === activeReportClassFilter;
        const searchMatch = row.textContent.toLowerCase().includes(search);
        row.style.display = classMatch && searchMatch ? '' : 'none';
    });
    rows.filter(row => row.hasAttribute('data-class-header')).forEach(header => {
        const classId = String(header.getAttribute('data-class-header'));
        const classMatch = activeReportClassFilter === 'all' || classId === activeReportClassFilter;
        const hasVisibleReport = rows.some(row => row.getAttribute('data-class-group') === classId && row.style.display !== 'none');
        header.style.display = classMatch && hasVisibleReport ? '' : 'none';
    });
}
function updateSelectedReportCount() {
    const selected = document.querySelectorAll('.report-card-select:checked').length;
    const count = document.getElementById('selectedReportCount');
    if (count) count.textContent = selected;
    const saveCount = document.getElementById('selectedSaveCount');
    if (saveCount) saveCount.textContent = selected;
    const saveButton = document.getElementById('saveSelectedReportsBtn');
    if (saveButton) saveButton.disabled = selected === 0;
    const master = document.getElementById('selectAllReportCards');
    if (master) {
        const visible = [...document.querySelectorAll('#reportTable tbody tr[data-class-group]')].filter(row => row.style.display !== 'none').map(row => row.querySelector('.report-card-select')).filter(Boolean);
        master.checked = visible.length > 0 && visible.every(box => box.checked);
        master.indeterminate = visible.some(box => box.checked) && !master.checked;
    }
}
function toggleAllVisibleReportCards(master) {
    document.querySelectorAll('#reportTable tbody tr[data-class-group]').forEach(row => {
        if (row.style.display !== 'none') {
            const box = row.querySelector('.report-card-select');
            if (box) box.checked = master.checked;
        }
    });
    updateSelectedReportCount();
}
async function printSelectedReportCards() {
    const ids = [...document.querySelectorAll('.report-card-select:checked')].map(box => box.value);
    if (!ids.length) { alert('Please select at least one report card to print.'); return; }
    const printWindow = window.open('', '_blank');
    if (!printWindow) { alert('Please allow pop-ups to print selected report cards.'); return; }
    printWindow.document.open();
    printWindow.document.write('<!doctype html><html><head><title>Selected JAZRO Report Cards</title><style>body{margin:0;background:#fff;font-family:Arial,sans-serif}.toolbar{display:none!important}.sheet{box-shadow:none!important;margin:0 auto!important;page-break-after:always!important}.sheet:last-child{page-break-after:auto!important}@page{size:A4;margin:0}</style></head><body><p style="font-family:Arial;padding:20px">Preparing selected report cards...</p></body></html>');
    printWindow.document.close();
    try {
        const docs = await Promise.all(ids.map(async id => {
            const response = await fetch('report_card_print.php?id=' + encodeURIComponent(id), {credentials:'same-origin'});
            if (!response.ok) throw new Error('Unable to load report card #' + id);
            const html = await response.text();
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            return parsed;
        }));
        const targetDoc = printWindow.document;
        targetDoc.head.innerHTML = '<meta charset="UTF-8"><title>Selected JAZRO Report Cards</title>';
        const seenStyles = new Set();
        docs.forEach(doc => {
            doc.querySelectorAll('style').forEach(style => {
                if (!seenStyles.has(style.textContent)) {
                    seenStyles.add(style.textContent);
                    targetDoc.head.appendChild(targetDoc.createElement('style')).textContent = style.textContent;
                }
            });
            doc.querySelectorAll('.sheet').forEach(sheet => targetDoc.body.appendChild(targetDoc.importNode(sheet, true)));
        });
        if (!targetDoc.querySelector('.sheet')) throw new Error('No report card pages were found.');
        const images = [...targetDoc.images];
        await Promise.all(images.map(img => img.complete ? Promise.resolve() : new Promise(resolve => { img.onload = resolve; img.onerror = resolve; })));
        printWindow.focus();
        setTimeout(() => printWindow.print(), 500);
    } catch (error) {
        printWindow.close();
        alert('Could not prepare selected report cards: ' + error.message);
    }
}


/* SAVE MULTIPLE REPORT CARDS AS INDIVIDUAL PDF FILES IN ONE ZIP */
async function renderReportCardPdf(reportId, studentName) {
    if (!window.html2canvas || !window.jspdf?.jsPDF) {
        throw new Error('PDF libraries could not load. Please check your internet connection.');
    }
    const response = await fetch('report_card_print.php?id=' + encodeURIComponent(reportId), {
        credentials: 'same-origin', cache: 'no-store'
    });
    if (!response.ok) throw new Error('Unable to load report card for ' + studentName + '.');
    const html = await response.text();
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    const sheets = [...parsed.querySelectorAll('.sheet')];
    if (!sheets.length) throw new Error('No printable report-card pages found for ' + studentName + '.');

    const style = document.createElement('style');
    style.textContent = [...parsed.querySelectorAll('style')].map(x => x.textContent).join('\n');
    document.head.appendChild(style);
    const staging = document.createElement('div');
    staging.style.cssText = 'position:fixed;left:-20000px;top:0;width:210mm;background:#fff;z-index:-1;';
    document.body.appendChild(staging);
    try {
        const pdf = new window.jspdf.jsPDF({orientation:'portrait', unit:'mm', format:'a4', compress:true});
        for (let i = 0; i < sheets.length; i++) {
            const clone = document.importNode(sheets[i], true);
            clone.style.cssText += ';width:210mm;min-height:297mm;margin:0;box-shadow:none;background:#fff;';
            staging.appendChild(clone);
            await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
            if (document.fonts?.ready) await document.fonts.ready;
            const imgs = [...clone.querySelectorAll('img')];
            await Promise.all(imgs.map(img => img.complete ? Promise.resolve() : new Promise(resolve => { img.onload = resolve; img.onerror = resolve; })));
            const canvas = await window.html2canvas(clone, {
                scale: 2, useCORS: true, allowTaint: false, backgroundColor: '#ffffff',
                logging: false, windowWidth: 1200, windowHeight: 1600, scrollX: 0, scrollY: 0
            });
            if (!canvas.width || !canvas.height) throw new Error('Could not render PDF page for ' + studentName + '.');
            if (i > 0) pdf.addPage('a4', 'portrait');
            pdf.addImage(canvas.toDataURL('image/jpeg', 0.96), 'JPEG', 0, 0, 210, 297, undefined, 'FAST');
            clone.remove();
        }
        const blob = pdf.output('blob');
        if (!blob || blob.size < 5000) throw new Error('Generated PDF is empty for ' + studentName + '.');
        return blob;
    } finally {
        staging.remove();
        style.remove();
    }
}

async function saveSelectedReportCards() {
    const selected = [...document.querySelectorAll('.report-card-select:checked')];
    if (!selected.length) { alert('Please select at least one report card to save.'); return; }
    if (!window.JSZip) { alert('ZIP library could not load. Please check your internet connection.'); return; }
    const button = document.getElementById('saveSelectedReportsBtn');
    const original = button ? button.innerHTML : '';
    if (button) { button.disabled = true; button.textContent = 'Preparing PDFs...'; }
    try {
        const zip = new JSZip();
        const usedNames = new Set();
        for (let i = 0; i < selected.length; i++) {
            const id = selected[i].value;
            const row = selected[i].closest('tr');
            const studentName = row?.querySelector('.name')?.textContent.trim() || ('Student_' + id);
            if (button) button.textContent = 'Saving ' + (i + 1) + ' of ' + selected.length + '...';
            const pdf = await renderReportCardPdf(id, studentName);
            let base = studentName.replace(/[^a-z0-9_-]+/gi, '_').replace(/^_+|_+$/g, '') || ('Student_' + id);
            let filename = base + '_Report_Card.pdf';
            let suffix = 2;
            while (usedNames.has(filename.toLowerCase())) filename = base + '_' + suffix++ + '_Report_Card.pdf';
            usedNames.add(filename.toLowerCase());
            zip.file(filename, pdf);
        }
        if (button) button.textContent = 'Creating ZIP...';
        const blob = await zip.generateAsync({type:'blob'});
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = 'JAZRO_Selected_Report_Cards.zip';
        document.body.appendChild(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(url), 30000);
    } catch (error) {
        alert('Could not save selected report cards: ' + error.message);
    } finally {
        if (button) { button.disabled = false; button.innerHTML = original; }
    }
}

/* TABLE SEARCH */

function filterTable(input, tableId) {
    if (tableId === 'reportTable') { applyReportTableFilters(); return; }
    const filter = input.value.toLowerCase();
    const rows = Array.from(document.querySelectorAll('#' + tableId + ' tbody tr'));

    // Filter report rows first. Class heading rows are shown only when
    // at least one report in that class matches the search.
    rows.filter(row => row.hasAttribute('data-class-group')).forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(filter) ? '' : 'none';
    });

    rows.filter(row => row.hasAttribute('data-class-header')).forEach(header => {
        const classId = header.getAttribute('data-class-header');
        const hasVisibleReport = rows.some(row =>
            row.getAttribute('data-class-group') === classId && row.style.display !== 'none'
        );
        header.style.display = (filter === '' || hasVisibleReport || header.textContent.toLowerCase().includes(filter)) ? '' : 'none';
    });

    // Keep the original behaviour for any non-grouped rows in other tables.
    rows.filter(row => !row.hasAttribute('data-class-group') && !row.hasAttribute('data-class-header')).forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(filter) ? '' : 'none';
    });
}

</script>

</body>
</html>
