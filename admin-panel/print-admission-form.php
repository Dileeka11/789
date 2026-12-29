<?php

// Include autoloader
require_once 'plugin/dompdf/autoload.inc.php';
include '../class/include.php';
include './auth.php';

use Dompdf\Dompdf;

$course = isset($_GET['course']) ? $_GET['course'] : '';
$center_id = isset($_GET['center']) ? $_GET['center'] : '';
$year = isset($_GET['course_year']) ? $_GET['course_year'] : '';
$batch = isset($_GET['course_batch']) ? $_GET['course_batch'] : '';
$start_time = isset($_GET['start_time']) ? trim($_GET['start_time']) : '';
$end_time = isset($_GET['end_time']) ? trim($_GET['end_time']) : '';
$exam_date = isset($_GET['exam_date']) ? trim($_GET['exam_date']) : '';

if ($course === '' || $center_id === '' || $year === '' || $batch === '') {
    die('Please select course year, batch and course.');
}

function admEsc($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// 1 -> 1st, 2 -> 2nd, 3 -> 3rd, 4 -> 4th
function admBatchOrdinal($n) {
    $n = (int) $n;
    $suffix = 'th';
    if (!in_array($n % 100, array(11, 12, 13))) {
        switch ($n % 10) {
            case 1: $suffix = 'st'; break;
            case 2: $suffix = 'nd'; break;
            case 3: $suffix = 'rd'; break;
        }
    }
    return $n . '<sup>' . $suffix . '</sup>';
}

$STUDENTS = new Student(NULL);
$students = $STUDENTS->getStudentIDArrayByCourseAndBatchWithOutDrop($course, $year, $batch, $center_id);

$CENTER = new Centers($center_id);
$COURSE = new Course($course);

if ($COURSE->fullpart == 1) {
    $course_type = 'Full Time';
} else if ($COURSE->fullpart == 2) {
    $course_type = 'Part Time';
} else {
    $course_type = 'Short Time';
}

$center_name = trim($CENTER->center_name);
$center_heading = (stripos($center_name, 'Youth') !== false || stripos($center_name, 'Cent') !== false)
        ? $center_name
        : 'National Youth Centre – ' . $center_name;

// Exam date and time selected on the report page. The date at point 06 is written by hand.
$exam_date_ts = $exam_date !== '' ? strtotime($exam_date) : false;
$exam_date_display = $exam_date_ts ? '<span style="border-bottom:1px dotted #000; font-weight:bold;">' . date('Y-m-d', $exam_date_ts) . '</span>' : '………………';
$time_display = '';
if ($start_time !== '' && $end_time !== '') {
    $time_display = admEsc(date('g.i A', strtotime($start_time)) . ' - ' . date('g.i A', strtotime($end_time)));
}

$dotted = 'border-bottom:1px dotted #000; font-weight:bold;';

$html = '<html><head><meta charset="utf-8"><style>
    @page { size: A4 portrait; margin: 40px 50px; }
    body { font-family: "Times New Roman", Times, serif; font-size: 15px; }
    .row { margin: 0 0 14px 0; }
    .box { border:1px solid #000; border-radius:14px; padding:10px 14px; font-family: Calibri, Arial, sans-serif; font-size:13px; margin:18px 0 14px 0; }
    .box p { margin: 0 0 8px 0; }
</style></head><body>';

if (empty($students)) {
    $html .= '<p>No students found for the selected course, year and batch.</p>';
}

$total = count($students);
$students = array_values((array) $students);
foreach ($students as $i => $student) {
    $STUDENT = new Student($student);

    $html .= '<div' . ($i < $total - 1 ? ' style="page-break-after:always;"' : '') . '>';
    $html .= '<div style="text-align:center; font-family: Calibri, Arial, sans-serif; font-weight:bold; font-size:17px; margin:0 0 16px 0;">' . admEsc($center_heading) . '</div>';

    $html .= '<div class="row">Admission form for <u>' . admEsc($COURSE->cname) . ' (' . $course_type . ')</u> final examination</div>';
    $html .= '<div class="row" style="text-align:center; padding-left:180px;">Year<b>:</b> <u>' . admEsc($year) . '</u> &nbsp; Batch : <u>' . admBatchOrdinal($batch) . ' Batch</u></div>';

    $html .= '<div class="row">01. Exam Date: ' . $exam_date_display . ($time_display !== '' ? ' &nbsp;&nbsp; Time: <span style="' . $dotted . '">' . $time_display . '</span>' : '') . '</div>';
    $html .= '<div class="row">02. Examination Number: <span style="' . $dotted . '">' . admEsc($STUDENT->id) . '</span></div>';
    $html .= '<div class="row">03. Name with Initials: <span style="' . $dotted . '">' . admEsc(trim($STUDENT->fname . ' ' . $STUDENT->lname)) . '</span></div>';
    $html .= '<div class="row">04. National Identity Card Number: <span style="' . $dotted . '">' . admEsc($STUDENT->nic) . '</span></div>';

    $html .= '<div class="row">05. Signature of student: …………………… &nbsp;&nbsp;&nbsp;&nbsp; 06. Date: ………………</div>';

    $html .= '<div class="box">';
    $html .= '<p>All the examinations are held in the lecture halls of the ' . admEsc($center_heading) . ' and the candidates should be at the Centre before 30 minutes of the commencement of examinations on the relevant days. The time table of the examination is attached hereto.</p>';
    $html .= '<p style="margin:0;">Please note that it is compulsory to bring this completed admission form, when you come to sit the examination.</p>';
    $html .= '</div>';

    $html .= '<div class="row">This candidate is allowed to sit for this written / practical examination.</div>';

    $html .= '<div style="height:55px;"></div>';
    $html .= '<div style="line-height:1.35;">Officer In Charge (Training Division)<br>National Youth Services Council<br>' . admEsc($center_name) . '.</div>';

    // ---- Cut-off section (below dashed line) ----
    $html .= '<div style="border-top:1px dashed #000; margin:12px -50px 16px -50px;"></div>';
    $html .= '<div class="row">Name of the Course : <span style="' . $dotted . '">' . admEsc($COURSE->cname) . '</span> &nbsp;(' . $course_type . ')</div>';
    $html .= '<div class="row">Examination Number: <span style="' . $dotted . '">' . admEsc($STUDENT->id) . '</span></div>';
    $html .= '<div class="row">Name of the Candidate: <span style="' . $dotted . '">' . admEsc(trim($STUDENT->fname . ' ' . $STUDENT->lname)) . '</span></div>';
    $html .= '<div class="row">National Identity Card Number: <span style="' . $dotted . '">' . admEsc($STUDENT->nic) . '</span></div>';

    $th = 'border:1px solid #000; padding:4px; font-weight:bold; text-align:center; vertical-align:middle;';
    $td = 'border:1px solid #000; padding:3px 6px; height:20px;';
    $html .= '<table style="width:100%; border-collapse:collapse; font-size:14px; margin:6px 0 22px 0;">';
    $html .= '<tr><th style="' . $th . ' width:26%;">Paper / Test</th><th style="' . $th . ' width:16%;">Date</th><th style="' . $th . ' width:14%;">Time</th><th style="' . $th . ' width:16%;">Candidate&rsquo;s<br>Signature</th><th style="' . $th . ' width:16%;">Initials of<br>Investigator</th></tr>';
    foreach (array('Theory Test', 'Practical Test') as $test) {
        $html .= '<tr><td style="' . $td . '">' . $test . '</td><td style="' . $td . '"></td><td style="' . $td . '"></td><td style="' . $td . '"></td><td style="' . $td . '"></td></tr>';
    }
    $html .= '</table>';

    $html .= '<div class="row">Signature of Supervisor: &nbsp;………………………………</div>';
    $html .= '<div class="row">Supervisor&rsquo;s name &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: &nbsp;………………………………</div>';

    $html .= '</div>';
}

$html .= '</body></html>';

$dompdf = new Dompdf();
$options = $dompdf->getOptions();
$options->set(array('isRemoteEnabled' => true));
$dompdf->setOptions($options);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$dompdf->stream('Admission-forms-' . $course . '-' . $year . '-' . $batch . '.pdf', array('Attachment' => false));
