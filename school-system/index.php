<?php
require __DIR__ . '/db.php';

$p = $_GET['p'] ?? 'dashboard';
$pages = ['dashboard' => 'Dashboard', 'students' => 'Students', 'subjects' => 'Subjects', 'enrollments' => 'Enrollments', 'grades' => 'Grades'];
if (!isset($pages[$p])) $p = 'dashboard';

// Entity config: fields (label, type, options) and list columns
$E = [
  'students' => ['one' => 'Student',
    'fields' => ['name' => ['Full name'], 'level' => ['Grade level', 'select', ['7','8','9','10','11','12']], 'email' => ['Email']],
    'sql' => 'SELECT * FROM students', 'cols' => ['name' => 'Name', 'level' => 'Grade', 'email' => 'Email']],
  'subjects' => ['one' => 'Subject',
    'fields' => ['code' => ['Code'], 'name' => ['Subject name'], 'teacher' => ['Teacher']],
    'sql' => 'SELECT * FROM subjects', 'cols' => ['code' => 'Code', 'name' => 'Subject', 'teacher' => 'Teacher']],
  'enrollments' => ['one' => 'Enrollment',
    'fields' => ['student_id' => ['Student', 'fk', 'students'], 'subject_id' => ['Subject', 'fk', 'subjects'],
                 'section' => ['Section'], 'status' => ['Status', 'select', ['Pending','Enrolled','Dropped']]],
    'sql' => 'SELECT e.*, s.name AS student, b.name AS subject FROM enrollments e JOIN students s ON s.id=e.student_id JOIN subjects b ON b.id=e.subject_id',
    'cols' => ['student' => 'Student', 'subject' => 'Subject', 'section' => 'Section', 'status' => 'Status']],
];

// ---------- POST actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['t'], $_POST['t'] ?? '')) die('Invalid session token.');
    $a = $_POST['action'] ?? '';
    $ent = $_POST['entity'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($a === 'save' && isset($E[$ent])) {
        $vals = []; $err = null;
        foreach ($E[$ent]['fields'] as $k => $f) {
            $v = trim($_POST[$k] ?? '');
            if ($v === '') { $err = $f[0] . ' is required.'; break; }
            $vals[$k] = $v;
        }
        if (!$err && $ent === 'students' && !filter_var($vals['email'], FILTER_VALIDATE_EMAIL)) $err = 'Enter a valid email.';
        if (!$err) {
            try {
                if ($id) {
                    $set = implode(',', array_map(fn($k) => "$k=:$k", array_keys($vals)));
                    $db->prepare("UPDATE $ent SET $set WHERE id=:id")->execute($vals + ['id' => $id]);
                } else {
                    $cols = implode(',', array_keys($vals));
                    $ph = implode(',', array_map(fn($k) => ":$k", array_keys($vals)));
                    $db->prepare("INSERT INTO $ent ($cols) VALUES ($ph)")->execute($vals);
                }
                flash($E[$ent]['one'] . ' saved.');
            } catch (PDOException $ex) {
                $err = 'This student is already enrolled in that subject.';
            }
        }
        if ($err) { flash($err, 'bad'); $_SESSION['old'] = $_POST; go("?p=$ent&" . ($id ? "edit=$id" : 'add=1')); }
        go("?p=$ent");
    }
    if ($a === 'delete' && isset($E[$ent])) {
        $db->prepare("DELETE FROM $ent WHERE id=?")->execute([$id]);
        flash($E[$ent]['one'] . ' deleted.');
        go("?p=$ent");
    }
    if ($a === 'grade') {
        $q = [];
        foreach (['q1','q2','q3','q4'] as $k) {
            $v = trim($_POST[$k] ?? '');
            $q[] = $v === '' ? null : max(0, min(100, (float)$v));
        }
        $db->prepare('UPDATE enrollments SET q1=?,q2=?,q3=?,q4=? WHERE id=?')->execute([...$q, $id]);
        flash('Grades updated.');
        go('?p=grades' . (!empty($_POST['student']) ? '&student=' . (int)$_POST['student'] : ''));
    }
    go('?p=dashboard');
}

$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);
$old = $_SESSION['old'] ?? []; unset($_SESSION['old']);
$T = e($_SESSION['t']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>School Enrollment and Grading System</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<header><h1>School Enrollment and Grading System</h1><small>Registrar and teacher portal</small></header>
<nav>
<?php foreach ($pages as $k => $l): ?>
  <a href="?p=<?= $k ?>" class="<?= $k === $p ? 'on' : '' ?>"><?= $l ?></a>
<?php endforeach; ?>
</nav>
<main>
<?php if ($flash): ?><div class="flash <?= $flash[1] ?>"><?= e($flash[0]) ?></div><?php endif; ?>

<?php if ($p === 'dashboard'):
  $cnt = fn($t) => $db->query("SELECT COUNT(*) FROM $t")->fetchColumn();
  $enr = $db->query("SELECT * FROM enrollments WHERE status='Enrolled'")->fetchAll();
  $fs = array_values(array_filter(array_map('final_grade', $enr), fn($x) => $x !== null));
  $avg = $fs ? number_format(array_sum($fs) / count($fs), 1) : '—';
  $pass = $fs ? round(count(array_filter($fs, fn($x) => $x >= 75)) / count($fs) * 100) . '%' : '—';
  $per = $db->query("SELECT b.name, COUNT(e.id) AS c FROM subjects b LEFT JOIN enrollments e ON e.subject_id=b.id AND e.status='Enrolled' GROUP BY b.id")->fetchAll();
  $max = max(1, ...array_column($per, 'c'));
?>
  <div class="stats">
    <?php foreach ([[$cnt('students'),'Students'],[$cnt('subjects'),'Subjects'],[count($enr),'Active enrollments'],[$avg,'Average grade'],[$pass,'Pass rate']] as [$n,$l]): ?>
      <div class="card stat"><b><?= e($n) ?></b><span><?= $l ?></span></div>
    <?php endforeach; ?>
  </div>
  <div class="card"><h3>Enrollment per subject</h3>
    <?php foreach ($per as $r): ?>
      <div class="bar"><span><?= e($r['name']) ?></span><i style="width:<?= $r['c'] / $max * 60 ?>%"></i><b><?= $r['c'] ?></b></div>
    <?php endforeach; ?>
  </div>

<?php elseif (isset($E[$p])):
  $cfg = $E[$p];
  $q = trim($_GET['q'] ?? '');
  $sql = "SELECT * FROM ({$cfg['sql']})";
  $args = [];
  if ($q !== '') {
      $sql .= ' WHERE ' . implode(' OR ', array_map(fn($c) => "$c LIKE :q", array_keys($cfg['cols'])));
      $args = ['q' => "%$q%"];
  }
  $st = $db->prepare($sql . ' ORDER BY id DESC'); $st->execute($args); $rows = $st->fetchAll();
  $showForm = isset($_GET['add']) || isset($_GET['edit']);
  $row = [];
  if (isset($_GET['edit'])) { $s = $db->prepare("SELECT * FROM $p WHERE id=?"); $s->execute([(int)$_GET['edit']]); $row = $s->fetch() ?: []; }
  $row = $old ? $old : $row;
?>
  <?php if ($showForm): ?>
  <div class="card">
    <h3><?= isset($_GET['edit']) ? 'Edit' : 'Add' ?> <?= strtolower($cfg['one']) ?></h3>
    <form method="post" class="form">
      <input type="hidden" name="t" value="<?= $T ?>"><input type="hidden" name="action" value="save">
      <input type="hidden" name="entity" value="<?= $p ?>"><input type="hidden" name="id" value="<?= (int)($_GET['edit'] ?? 0) ?>">
      <?php foreach ($cfg['fields'] as $k => $f): ?>
        <label><?= $f[0] ?></label>
        <?php if (($f[1] ?? '') === 'select'): ?>
          <select name="<?= $k ?>"><?php foreach ($f[2] as $o): ?><option <?= ($row[$k] ?? '') == $o ? 'selected' : '' ?>><?= e($o) ?></option><?php endforeach; ?></select>
        <?php elseif (($f[1] ?? '') === 'fk'): ?>
          <select name="<?= $k ?>"><?php foreach ($db->query("SELECT id, name FROM {$f[2]} ORDER BY name") as $o): ?>
            <option value="<?= $o['id'] ?>" <?= ($row[$k] ?? '') == $o['id'] ? 'selected' : '' ?>><?= e($o['name']) ?></option><?php endforeach; ?></select>
        <?php else: ?>
          <input name="<?= $k ?>" value="<?= e($row[$k] ?? '') ?>">
        <?php endif; ?>
      <?php endforeach; ?>
      <div class="row"><button class="btn">Save</button> <a class="btn g" href="?p=<?= $p ?>">Cancel</a></div>
    </form>
  </div>
  <?php endif; ?>

  <div class="card">
    <form class="tools" method="get"><input type="hidden" name="p" value="<?= $p ?>">
      <input name="q" placeholder="Search <?= $p ?>…" value="<?= e($q) ?>">
      <button class="btn g">Search</button>
      <a class="btn" href="?p=<?= $p ?>&add=1">+ Add</a>
    </form>
    <div class="wrap"><table>
      <thead><tr><?php foreach ($cfg['cols'] as $l): ?><th><?= $l ?></th><?php endforeach; ?><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr>
          <?php foreach ($cfg['cols'] as $k => $l): ?><td><?= $k === 'status' ? '<span class="tag">' . e($r[$k]) . '</span>' : e($r[$k]) ?></td><?php endforeach; ?>
          <td class="act">
            <a class="btn g" href="?p=<?= $p ?>&edit=<?= $r['id'] ?>">Edit</a>
            <form method="post" onsubmit="return confirm('Delete this record? This cannot be undone.')">
              <input type="hidden" name="t" value="<?= $T ?>"><input type="hidden" name="action" value="delete">
              <input type="hidden" name="entity" value="<?= $p ?>"><input type="hidden" name="id" value="<?= $r['id'] ?>">
              <button class="btn g d">Delete</button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="9" class="mu">No records found.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </div>

<?php elseif ($p === 'grades'):
  $sid = (int)($_GET['student'] ?? 0);
  $studs = $db->query('SELECT id, name, level FROM students ORDER BY name')->fetchAll();
  $st = $db->prepare("SELECT e.*, s.name AS student, b.name AS subject FROM enrollments e JOIN students s ON s.id=e.student_id JOIN subjects b ON b.id=e.subject_id WHERE e.status!='Dropped'" . ($sid ? ' AND e.student_id=?' : '') . ' ORDER BY s.name');
  $st->execute($sid ? [$sid] : []); $rows = $st->fetchAll();
  $cur = array_values(array_filter($studs, fn($s) => $s['id'] == $sid))[0] ?? null;
  $fin = array_values(array_filter(array_map('final_grade', $rows), fn($x) => $x !== null));
?>
  <div class="card">
    <form method="get" class="tools noprint"><input type="hidden" name="p" value="grades">
      <select name="student" onchange="this.form.submit()"><option value="">All students</option>
        <?php foreach ($studs as $s): ?><option value="<?= $s['id'] ?>" <?= $s['id'] == $sid ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
      </select>
      <?php if ($cur): ?><button type="button" class="btn" onclick="print()">Print report card</button><?php endif; ?>
    </form>
    <?php if ($cur): ?><h3>Report card: <?= e($cur['name']) ?> (Grade <?= e($cur['level']) ?>)</h3><?php endif; ?>
    <div class="wrap"><table>
      <thead><tr><th>Student</th><th>Subject</th><th>Q1</th><th>Q2</th><th>Q3</th><th>Q4</th><th>Final</th><th>Remarks</th><th class="noprint"></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): [$rk, $c] = remark($r); $f = final_grade($r); ?>
        <tr><form method="post">
          <input type="hidden" name="t" value="<?= $T ?>"><input type="hidden" name="action" value="grade">
          <input type="hidden" name="id" value="<?= $r['id'] ?>"><input type="hidden" name="student" value="<?= $sid ?>">
          <td><?= e($r['student']) ?></td><td><?= e($r['subject']) ?></td>
          <?php foreach (['q1','q2','q3','q4'] as $k): ?><td><input class="g" type="number" min="0" max="100" step="0.1" name="<?= $k ?>" value="<?= e($r[$k]) ?>"></td><?php endforeach; ?>
          <td><b><?= $f ?? '—' ?></b></td><td class="<?= $c ?>"><?= $rk ?></td>
          <td class="noprint"><button class="btn g">Save</button></td>
        </form></tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="9" class="mu">No grades to show.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <?php if ($cur && $fin): ?><p><b>General average: <?= number_format(array_sum($fin) / count($fin), 1) ?></b></p><?php endif; ?>
  </div>
<?php endif; ?>
</main>
</body>
</html>
