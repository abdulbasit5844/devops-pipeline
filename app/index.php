<?php
require __DIR__ . '/db.php';
$conn = db_connect();

const MAX_SALARY = 99999999.99;   // DECIMAL(10,2)

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES); }

function redirect_with(string $msg): void {
    header('Location: index.php?msg=' . $msg);
    exit;
}

// Returns a list of validation errors; empty when the input is valid.
function validate(string $name, string $position, string $salary): array {
    $errors = [];
    if ($name === '')                 $errors[] = 'Name is required.';
    if (mb_strlen($name) > 50)        $errors[] = 'Name must be 50 characters or fewer.';
    if (mb_strlen($position) > 50)    $errors[] = 'Position must be 50 characters or fewer.';
    if (!is_numeric($salary))         $errors[] = 'Salary must be a number.';
    elseif ((float)$salary < 0)       $errors[] = 'Salary cannot be negative.';
    elseif ((float)$salary > MAX_SALARY) $errors[] = 'Salary is too large.';
    return $errors;
}

$messages = ['added' => 'Employee added.', 'updated' => 'Employee updated.', 'deleted' => 'Employee deleted.'];
$errors = [];
$form = ['id' => '', 'name' => '', 'position' => '', 'salary' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'add';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $stmt = $conn->prepare('DELETE FROM employees WHERE id = ?');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        redirect_with('deleted');
    }

    $name = trim($_POST['name'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $salaryText = trim($_POST['salary'] ?? '');
    $salaryText = $salaryText === '' ? '0' : $salaryText;
    $errors = validate($name, $position, $salaryText);

    if (!$errors) {
        $salary = (float)$salaryText;
        if ($action === 'update') {
            $stmt = $conn->prepare('UPDATE employees SET name = ?, position = ?, salary = ? WHERE id = ?');
            $stmt->bind_param('ssdi', $name, $position, $salary, $id);
            $stmt->execute();
            redirect_with('updated');
        }
        $stmt = $conn->prepare('INSERT INTO employees (name, position, salary) VALUES (?, ?, ?)');
        $stmt->bind_param('ssd', $name, $position, $salary);
        $stmt->execute();
        redirect_with('added');
    }
    // Keep what the user typed so they can correct it.
    $form = ['id' => $action === 'update' ? $id : '', 'name' => $name, 'position' => $position, 'salary' => $salaryText];
} elseif (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $conn->prepare('SELECT id, name, position, salary FROM employees WHERE id = ?');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $form = $stmt->get_result()->fetch_assoc() ?: $form;
}

$q = trim($_GET['q'] ?? '');
$like = '%' . addcslashes($q, '%_\\') . '%';
$stmt = $conn->prepare('SELECT id, name, position, salary FROM employees WHERE name LIKE ? OR position LIKE ? ORDER BY id');
$stmt->bind_param('ss', $like, $like);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$editing = $form['id'] !== '';
$env = getenv('APP_ENV_LABEL') ?: 'Part I';
$flash = $messages[$_GET['msg'] ?? ''] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Employee Directory</title>
  <style>
    body { font-family: system-ui, sans-serif; max-width: 820px; margin: 2rem auto; padding: 0 1rem; color: #222; }
    table { border-collapse: collapse; width: 100%; }
    th, td { border: 1px solid #ccc; padding: 8px; text-align: left; overflow-wrap: anywhere; }
    th { background: #f0f4f8; }
    form { margin: 1rem 0; display: flex; gap: .5rem; flex-wrap: wrap; }
    td form { display: inline; margin: 0; }
    input, button { padding: 8px; }
    td button { padding: 3px 8px; }
    .tag { background: #087a3c; color: #fff; padding: 2px 8px; border-radius: 4px; font-size: .8rem; }
    #flash { background: #e6f6ec; border: 1px solid #087a3c; padding: 8px; }
    #errors { background: #fdeaea; border: 1px solid #b00020; padding: 8px 8px 8px 28px; }
  </style>
</head>
<body>
  <h1>Employee Directory <span class="tag"><?= e($env) ?></span></h1>
  <p>Served by container <code><?= e(gethostname()) ?></code> &middot;
     database host <code><?= e(getenv('MYSQL_HOST') ?: 'db') ?></code> &middot;
     <a id="health-link" href="health.php">health check</a></p>

  <?php if ($flash): ?><p id="flash" role="status"><?= e($flash) ?></p><?php endif; ?>
  <?php if ($errors): ?>
    <ul id="errors" role="alert"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
  <?php endif; ?>

  <form id="search-form" method="get" action="index.php">
    <input id="search" name="q" value="<?= e($q) ?>" placeholder="Search name or position" aria-label="Search">
    <button id="search-btn" type="submit">Search</button>
    <a id="clear-search" href="index.php">Clear</a>
  </form>

  <p><span id="count"><?= count($rows) ?></span> employee(s)</p>
  <table id="employees">
    <thead><tr><th>ID</th><th>Name</th><th>Position</th><th>Salary (Rs.)</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
      <tr data-id="<?= (int)$row['id'] ?>">
        <td class="id"><?= (int)$row['id'] ?></td>
        <td class="name"><?= e($row['name']) ?></td>
        <td class="position"><?= e($row['position']) ?></td>
        <td class="salary"><?= number_format((float)$row['salary'], 2) ?></td>
        <td>
          <a class="edit" href="index.php?edit=<?= (int)$row['id'] ?>">Edit</a>
          <form method="post" action="index.php">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
            <button class="delete" type="submit">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php if (!$rows): ?><p id="no-results">No employees found.</p><?php endif; ?>

  <h2 id="form-title"><?= $editing ? 'Edit employee' : 'Add employee' ?></h2>
  <form id="employee-form" method="post" action="index.php">
    <input type="hidden" name="action" value="<?= $editing ? 'update' : 'add' ?>">
    <input type="hidden" name="id" value="<?= e($form['id']) ?>">
    <input id="name" name="name" value="<?= e($form['name']) ?>" placeholder="Name" aria-label="Name" required>
    <input id="position" name="position" value="<?= e($form['position']) ?>" placeholder="Position" aria-label="Position">
    <input id="salary" name="salary" value="<?= e($form['salary']) ?>" type="number" step="0.01" placeholder="Salary" aria-label="Salary">
    <button id="save" type="submit"><?= $editing ? 'Save changes' : 'Add employee' ?></button>
    <?php if ($editing): ?><a id="cancel-edit" href="index.php">Cancel</a><?php endif; ?>
  </form>
</body>
</html>
