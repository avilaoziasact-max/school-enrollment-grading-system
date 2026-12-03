<?php
session_start();
if (empty($_SESSION['t'])) $_SESSION['t'] = bin2hex(random_bytes(16));

@mkdir(__DIR__ . '/data', 0777, true);
$db = new PDO('sqlite:' . __DIR__ . '/data/school.db');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
$db->exec('PRAGMA foreign_keys = ON');

// Migration: create tables if missing
$db->exec("
CREATE TABLE IF NOT EXISTS students (
  id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, level TEXT NOT NULL, email TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS subjects (
  id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT NOT NULL, name TEXT NOT NULL, teacher TEXT NOT NULL);
CREATE TABLE IF NOT EXISTS enrollments (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
  subject_id INTEGER NOT NULL REFERENCES subjects(id) ON DELETE CASCADE,
  section TEXT NOT NULL, status TEXT NOT NULL DEFAULT 'Pending',
  q1 REAL, q2 REAL, q3 REAL, q4 REAL,
  UNIQUE(student_id, subject_id));
");

// Seeder: demo data on first run
if (!$db->query('SELECT COUNT(*) FROM students')->fetchColumn()) {
    $db->exec("
    INSERT INTO students (name, level, email) VALUES
      ('Maria Santos','10','maria@school.ph'),('Juan dela Cruz','10','juan@school.ph'),('Ana Reyes','9','ana@school.ph');
    INSERT INTO subjects (code, name, teacher) VALUES
      ('MATH10','Mathematics 10','Mr. Garcia'),('SCI10','Science 10','Ms. Lopez'),('ENG10','English 10','Mrs. Tan');
    INSERT INTO enrollments (student_id, subject_id, section, status, q1, q2, q3, q4) VALUES
      (1,1,'10-Rizal','Enrolled',92,90,94,91),(1,2,'10-Rizal','Enrolled',88,85,90,87),
      (2,1,'10-Rizal','Enrolled',72,70,74,73),(2,3,'10-Rizal','Enrolled',80,78,NULL,NULL),
      (3,3,'9-Bonifacio','Pending',NULL,NULL,NULL,NULL);
    ");
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function flash($m, $c = 'ok') { $_SESSION['flash'] = [$m, $c]; }
function go($url) { header('Location: ' . $url); exit; }

function final_grade($r) {
    $v = array_filter([$r['q1'], $r['q2'], $r['q3'], $r['q4']], fn($x) => $x !== null);
    return $v ? round(array_sum($v) / count($v), 1) : null;
}
function remark($r) {
    $f = final_grade($r);
    if ($f === null) return ['—', ''];
    $done = $r['q1'] !== null && $r['q2'] !== null && $r['q3'] !== null && $r['q4'] !== null;
    return $f >= 75 ? [$done ? 'Passed' : 'On track', 'ok'] : [$done ? 'Failed' : 'At risk', 'bad'];
}
