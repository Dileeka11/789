<?php
include '../class/include.php';
include './auth.php';

$paper_id  = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$period_id = isset($_GET['period']) ? (int) $_GET['period'] : 0;

$EXAM_PAPER = new ExamPaper($paper_id);
$COURSE     = new Course($EXAM_PAPER->course_id);
$EXAMPERIOD = new ExamPeriod($EXAM_PAPER->exam_period_id);

$PAPER_QUES = new ExamPaperQuestions(null);
// Oldest first: question 1 is the first question added to the paper.
$all_selected_questions = $PAPER_QUES->getQuestionsByExamPaperId($paper_id, 'ASC');

// Keep simple inline formatting from the editor, drop block wrappers (<p>, <div>) that break the layout.
function exam_clean($html)
{
    $html = strip_tags((string) $html, '<b><strong><i><em><u><sup><sub><br><span>');
    $html = preg_replace('/^(\s|&nbsp;|<br\s*\/?>)+|(\s|&nbsp;|<br\s*\/?>)+$/i', '', $html);
    return trim($html);
}

// Join every language the course is taught in, one per line.
function exam_text($COURSE, $en, $si, $ta)
{
    $parts = [];
    if ($COURSE->english_lang == 1 && exam_clean($en) !== '') $parts[] = exam_clean($en);
    if ($COURSE->sinhala_lang == 1 && exam_clean($si) !== '') $parts[] = exam_clean($si);
    if ($COURSE->tamil_lang == 1 && exam_clean($ta) !== '') $parts[] = exam_clean($ta);
    return implode('<br>', $parts);
}

$can_edit = isset($_SESSION['type']) && in_array((int) $_SESSION['type'], [1, 4, 14], true);
$default_session = trim($EXAMPERIOD->year . ' ' . date('F'));
?>
<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <title>Print Exam Paper - <?= htmlspecialchars($COURSE->cname) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="assets/images/favicon.ico">
    <style>
        :root {
            --font-size: 11pt;
            --q-gap: 3mm;
            --ans-gap: 0.6mm;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: #e9ebef;
            font-family: Calibri, Carlito, "Segoe UI", Arial, "Iskoola Pota", "Nirmala UI", sans-serif;
            color: #000;
        }

        /* ---------- toolbar (screen only) ---------- */
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 10;
            background: #fff;
            border-bottom: 1px solid #ccd;
            padding: 10px 16px;
            display: flex;
            flex-wrap: wrap;
            gap: 10px 18px;
            align-items: flex-end;
            font-size: 13px;
        }

        .toolbar label { display: flex; flex-direction: column; gap: 3px; color: #444; }
        .toolbar input, .toolbar select { padding: 4px 6px; border: 1px solid #bbb; border-radius: 4px; font-size: 13px; }
        .toolbar input[type=number] { width: 70px; }
        .toolbar .actions { margin-left: auto; display: flex; gap: 8px; }
        .toolbar button { padding: 7px 14px; border: 0; border-radius: 4px; cursor: pointer; font-size: 13px; }
        .btn-print { background: #5156be; color: #fff; }
        .btn-light { background: #eef0f4; color: #333; }
        .hint { width: 100%; color: #666; font-size: 12px; margin: 0; }

        /* ---------- A4 sheets ---------- */
        #pages { padding: 20px 0 40px; }

        .sheet {
            width: 210mm;
            height: 296.5mm; /* a hair under A4 so the browser never adds a blank page */
            margin: 0 auto 14px;
            background: #fff;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .15);
            padding: 12mm 15mm 14mm 18mm;
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
        }

        .sheet .content { flex: 1; position: relative; overflow: hidden; }

        .sheet .page-no {
            position: absolute;
            bottom: 6mm;
            left: 0;
            right: 0;
            text-align: center;
            font-size: 9pt;
            color: #444;
        }

        /* ---------- letterhead ---------- */
        .letterhead { font-family: "Times New Roman", Times, serif; margin-bottom: 4mm; }
        .lh-top { display: flex; align-items: center; justify-content: space-between; }
        .lh-top img { height: 27mm; width: auto; }
        .lh-title { flex: 1; text-align: center; font-weight: bold; font-size: 16pt; line-height: 1.2; padding: 0 4mm; }
        .lh-info {
            display: flex;
            justify-content: space-between;
            font-weight: bold;
            font-size: 12.5pt;
            border-bottom: 1.5px solid #000;
            padding: 2mm 4mm 1mm;
            margin-top: 1mm;
        }

        /* ---------- questions ---------- */
        .q {
            position: relative;
            padding-top: var(--q-gap);
            font-size: var(--font-size);
            break-inside: avoid;
            page-break-inside: avoid;
        }

        .q-text { display: flex; gap: 1.5mm; line-height: 1.3; }
        .q-no { min-width: 7mm; color: #333; }
        .q-answers { padding-left: 8.5mm; margin-top: 1mm; }
        .q-answers .ans { line-height: 1.3; margin-bottom: var(--ans-gap); }
        .q-answers .lbl { display: inline-block; min-width: 6mm; }
        .q img.q-img { max-width: 60%; max-height: 55mm; margin: 1.5mm 0; display: block; }
        .ans img { max-height: 30mm; max-width: 45%; vertical-align: middle; }

        /* per-question controls (screen only) */
        .q-ctrl {
            position: absolute;
            right: -2mm;
            top: var(--q-gap);
            display: none;
            gap: 4px;
            font-size: 11px;
            background: #fff;
            border: 1px solid #ccd;
            border-radius: 4px;
            padding: 2px 4px;
            align-items: center;
            font-family: Arial, sans-serif;
        }

        .q:hover { outline: 1px dashed #9aa3ff; }
        .q:hover .q-ctrl { display: flex; }
        .q-ctrl a.edit { font-size: 11px; padding: 2px 8px; border-radius: 3px; background: #2ab57d; color: #fff; text-decoration: none; }
        .q-ctrl input { width: 44px; font-size: 11px; padding: 1px 3px; }
        .q-ctrl button { font-size: 11px; padding: 2px 6px; cursor: pointer; border: 1px solid #bbb; background: #f5f5f5; border-radius: 3px; }
        .q.forced .q-ctrl button.brk { background: #5156be; color: #fff; border-color: #5156be; }
        .q.adjusted .q-ctrl { display: flex; }
        .q.adjusted { outline: 1px dotted #f0a020; }

        #source { display: none; }

        /* while saving the PDF, hide the on-screen helpers */
        body.capturing .q-ctrl { display: none !important; }
        body.capturing .q, body.capturing .q:hover { outline: none !important; }
        body.capturing .sheet { box-shadow: none; }

        /* ---------- print ---------- */
        @page { size: A4; margin: 0; }

        @media print {
            body { background: #fff; }
            .toolbar, .q-ctrl { display: none !important; }
            #pages { padding: 0; }
            .sheet { margin: 0; box-shadow: none; page-break-after: always; break-after: page; }
            .sheet:last-child { page-break-after: auto; break-after: auto; }
            .q:hover, .q.adjusted { outline: none; }
        }
    </style>
</head>

<body>

    <div class="toolbar">
        <label>Exam title
            <input type="text" id="opt-exam" value="Final Examination" style="width:170px">
        </label>
        <label>Year / Month
            <input type="text" id="opt-session" value="<?= htmlspecialchars($default_session) ?>" style="width:120px">
        </label>
        <label>Left note
            <input type="text" id="opt-left" value="Answer all the questions. (100 Marks)" style="width:250px">
        </label>
        <label>Time
            <input type="text" id="opt-time" value="Time: 1 1/2 Hours" style="width:140px">
        </label>
        <label>Font size (pt)
            <input type="number" id="opt-font" value="11" min="8" max="16" step="0.5">
        </label>
        <label>Space between questions (mm)
            <input type="number" id="opt-gap" value="3" min="0" max="20" step="0.5">
        </label>
        <label>Space between answers (mm)
            <input type="number" id="opt-ans" value="0.6" min="0" max="8" step="0.2">
        </label>
        <label>Answer labels
            <select id="opt-labels">
                <option value="num" selected>1. 2. 3. 4.</option>
                <option value="alpha">(a) (b) (c) (d)</option>
                <option value="none">None</option>
            </select>
        </label>
        <div class="actions">
            <a href="view-exam-paper-questions.php?id=<?= $paper_id ?>&period=<?= $period_id ?>"><button type="button" class="btn-light">Back</button></a>
            <button type="button" class="btn-light" onclick="location.reload()" title="Load the latest question text after editing">Refresh</button>
            <button type="button" class="btn-light" id="btn-reset">Reset adjustments</button>
            <button type="button" class="btn-light" id="btn-pdf">Save PDF</button>
            <button type="button" class="btn-print" onclick="window.print()">Print</button>
        </div>
        <p class="hint">
            A question is never split across two pages. Hover over a question to <b>Edit</b> it (opens in a new tab; save there, then press <b>Refresh</b> here), push it to the next page
            (<b>Next page</b>) or add extra space above it (<b>+mm</b>). Settings are saved for this paper on this computer.
            In the print dialog choose A4, margins "None" or "Default", and turn off "Headers and footers".
        </p>
    </div>

    <!-- Letterhead template (copied onto page 1) -->
    <template id="tpl-letterhead">
        <div class="letterhead">
            <div class="lh-top">
                <img src="assets/images/exam/emblem.png" alt="">
                <div class="lh-title">
                    National Youth Services Council<br>
                    <?= htmlspecialchars($COURSE->cname) ?><br>
                    <span data-bind="opt-exam"></span><br>
                    <span data-bind="opt-session"></span>
                </div>
                <img src="assets/images/exam/nysc-logo.png" alt="">
            </div>
            <div class="lh-info">
                <span data-bind="opt-left"></span>
                <span data-bind="opt-time"></span>
            </div>
        </div>
    </template>

    <!-- All questions, in order. JavaScript lays them out on A4 pages. -->
    <div id="source">
        <?php
        $no = 0;
        foreach ($all_selected_questions as $row) {
            $QUESTION = new Question($row['qu_id']);
            $no++;
            $q_text = exam_text($COURSE, $QUESTION->question, $QUESTION->question_sinhala, $QUESTION->question_tamil);
            $answers = [];
            for ($i = 1; $i <= 4; $i++) {
                $a_text = exam_text($COURSE, $QUESTION->{"answer_$i"}, $QUESTION->{"answer_{$i}_sinhala"}, $QUESTION->{"answer_{$i}_tamil"});
                // Drop a leading bullet typed into the answer, so the printed number is not followed by "•".
                $a_text = preg_replace('/^((?:\s|&nbsp;|<[^>]*>)*)(?:•|&bull;|●|▪|◦)\s*/u', '$1', (string) $a_text);
                $answers[$i] = [
                    'text'  => $a_text,
                    'image' => $QUESTION->{"image_answer_$i"},
                ];
            }
        ?>
            <div class="q" data-qid="<?= (int) $QUESTION->id ?>">
                <div class="q-text">
                    <span class="q-no"><?= $no ?>.</span>
                    <span><?= $q_text ?></span>
                </div>
                <?php if (!empty($QUESTION->image_name)) { ?>
                    <div class="q-answers"><img class="q-img" src="../nc_assets/uploads/questions/<?= htmlspecialchars($QUESTION->image_name) ?>" alt=""></div>
                <?php } ?>
                <div class="q-answers">
                    <?php foreach ($answers as $i => $ans) { ?>
                        <div class="ans">
                            <span class="lbl" data-i="<?= $i ?>"></span><?= $ans['text'] ?>
                            <?php if (!empty($ans['image'])) { ?>
                                <img src="../nc_assets/uploads/questions/options/<?= htmlspecialchars($ans['image']) ?>" alt="">
                            <?php } ?>
                        </div>
                    <?php } ?>
                </div>
                <div class="q-ctrl">
                    <?php if ($can_edit) { ?>
                        <a href="edit-questions.php?id=<?= (int) $QUESTION->id ?>" target="_blank" class="edit" title="Edit this question in a new tab, save it, then come back and press Refresh">Edit</a>
                    <?php } ?>
                    <button type="button" class="brk" title="Start this question on a new page">Next page</button>
                    <span>+</span><input type="number" class="space" min="0" max="150" step="1" value="0" title="Extra space above this question (mm)"><span>mm</span>
                </div>
            </div>
        <?php } ?>
    </div>

    <div id="pages"></div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script>
        (function() {
            var STORE_KEY = 'examPrint:<?= $paper_id ?>';
            var saved = {};
            try { saved = JSON.parse(localStorage.getItem(STORE_KEY)) || {}; } catch (e) {}
            saved.opts = saved.opts || {};
            saved.q = saved.q || {};

            var optIds = ['opt-exam', 'opt-session', 'opt-left', 'opt-time', 'opt-font', 'opt-gap', 'opt-ans', 'opt-labels'];
            var questions = Array.prototype.slice.call(document.querySelectorAll('#source .q'));
            var pagesEl = document.getElementById('pages');

            function save() {
                try { localStorage.setItem(STORE_KEY, JSON.stringify(saved)); } catch (e) {}
            }

            // Restore saved values.
            optIds.forEach(function(id) {
                if (saved.opts[id] !== undefined) document.getElementById(id).value = saved.opts[id];
            });
            questions.forEach(function(q) {
                var s = saved.q[q.dataset.qid] || {};
                q.querySelector('.space').value = s.space || 0;
                q.classList.toggle('forced', !!s.brk);
            });

            function applyOptions() {
                var root = document.documentElement.style;
                root.setProperty('--font-size', (parseFloat(val('opt-font')) || 11) + 'pt');
                root.setProperty('--q-gap', (parseFloat(val('opt-gap')) || 0) + 'mm');
                root.setProperty('--ans-gap', (parseFloat(val('opt-ans')) || 0) + 'mm');

                var mode = val('opt-labels');
                document.querySelectorAll('.lbl').forEach(function(l) {
                    var i = parseInt(l.dataset.i, 10);
                    l.textContent = mode === 'alpha' ? '(' + 'abcd'[i - 1] + ')' : mode === 'num' ? i + '.' : '';
                    l.style.display = mode === 'none' ? 'none' : '';
                });

                questions.forEach(function(q) {
                    var space = parseFloat(q.querySelector('.space').value) || 0;
                    q.style.marginTop = space + 'mm';
                    q.classList.toggle('adjusted', space > 0 || q.classList.contains('forced'));
                });
            }

            function val(id) {
                return document.getElementById(id).value;
            }

            function newSheet(withLetterhead) {
                var sheet = document.createElement('div');
                sheet.className = 'sheet';
                if (withLetterhead) {
                    var lh = document.getElementById('tpl-letterhead').content.cloneNode(true);
                    lh.querySelectorAll('[data-bind]').forEach(function(el) {
                        el.textContent = val(el.dataset.bind);
                    });
                    sheet.appendChild(lh);
                }
                var content = document.createElement('div');
                content.className = 'content';
                sheet.appendChild(content);
                var no = document.createElement('div');
                no.className = 'page-no';
                sheet.appendChild(no);
                pagesEl.appendChild(sheet);
                return content;
            }

            function fits(content) {
                return content.scrollHeight <= content.clientHeight + 1;
            }

            // Lay the questions out page by page. A question that does not fit, or is marked
            // "Next page", starts a new page, so no question is split between two pages.
            function paginate() {
                applyOptions();
                pagesEl.innerHTML = '';
                var content = newSheet(true);

                questions.forEach(function(q) {
                    var forced = q.classList.contains('forced');
                    if (forced && content.children.length) content = newSheet(false);
                    content.appendChild(q);
                    if (!fits(content) && content.children.length > 1) {
                        content = newSheet(false);
                        content.appendChild(q);
                    }
                });

                var sheets = pagesEl.querySelectorAll('.sheet');
                sheets.forEach(function(s, i) {
                    s.querySelector('.page-no').textContent = 'Page ' + (i + 1) + ' of ' + sheets.length;
                });
            }

            // Toolbar changes.
            optIds.forEach(function(id) {
                document.getElementById(id).addEventListener('input', function() {
                    saved.opts[id] = this.value;
                    save();
                    paginate();
                });
            });

            // Per-question controls.
            questions.forEach(function(q) {
                var id = q.dataset.qid;
                q.querySelector('.brk').addEventListener('click', function() {
                    q.classList.toggle('forced');
                    saved.q[id] = saved.q[id] || {};
                    saved.q[id].brk = q.classList.contains('forced');
                    save();
                    paginate();
                });
                q.querySelector('.space').addEventListener('input', function() {
                    saved.q[id] = saved.q[id] || {};
                    saved.q[id].space = parseFloat(this.value) || 0;
                    save();
                    paginate();
                });
            });

            document.getElementById('btn-reset').addEventListener('click', function() {
                if (!confirm('Remove all page breaks and extra spaces for this paper?')) return;
                saved.q = {};
                save();
                questions.forEach(function(q) {
                    q.classList.remove('forced');
                    q.querySelector('.space').value = 0;
                });
                paginate();
            });

            // Save PDF: each A4 page is captured as an image (keeps Sinhala / Tamil text exactly as on screen).
            document.getElementById('btn-pdf').addEventListener('click', function() {
                var btn = this;
                if (!window.html2canvas || !window.jspdf) {
                    alert('PDF tools could not load (internet needed). Use Print and choose "Save as PDF".');
                    return;
                }
                btn.disabled = true;
                btn.textContent = 'Creating PDF...';
                document.body.classList.add('capturing');
                var pdf = new window.jspdf.jsPDF({ unit: 'mm', format: 'a4', orientation: 'portrait' });
                var sheets = Array.prototype.slice.call(pagesEl.querySelectorAll('.sheet'));
                var chain = Promise.resolve();
                sheets.forEach(function(sheet, i) {
                    chain = chain.then(function() {
                        return html2canvas(sheet, { scale: 2.5, backgroundColor: '#ffffff', useCORS: true });
                    }).then(function(canvas) {
                        if (i > 0) pdf.addPage();
                        pdf.addImage(canvas.toDataURL('image/jpeg', 0.92), 'JPEG', 0, 0, 210, 297);
                    });
                });
                chain.then(function() {
                    pdf.save(<?= json_encode(preg_replace('/[^A-Za-z0-9]+/', '-', $COURSE->cname . ' exam paper ' . $EXAMPERIOD->year)) ?> + '.pdf');
                }).catch(function(e) {
                    alert('Could not create the PDF: ' + e);
                }).then(function() {
                    document.body.classList.remove('capturing');
                    btn.disabled = false;
                    btn.textContent = 'Save PDF';
                });
            });

            // Wait for logos and question images so the heights are right.
            window.addEventListener('load', paginate);
            if (document.fonts && document.fonts.ready) document.fonts.ready.then(paginate);
            paginate();
        })();
    </script>
</body>

</html>
