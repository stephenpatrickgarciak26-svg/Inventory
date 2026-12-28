<?php
$sessionLifetime = 0;
session_start();

if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';

$databaseError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'delete_user') {
        $username = (string) ($_POST['username'] ?? '');
        $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM user WHERE LOWER(User_Type) = 'admin'")->fetchColumn();
        $userType = $pdo->prepare('SELECT User_Type FROM user WHERE Username = :username');
        $userType->execute(['username' => $username]);
        $targetType = $userType->fetchColumn();

        if (strtolower((string) $targetType) !== 'admin' || $adminCount > 1) {
            $delete = $pdo->prepare('DELETE FROM user WHERE Username = :username');
            $delete->execute(['username' => $username]);
        }
    }

    if ($action === 'edit_user') {
        $oldUsername = (string) ($_POST['old_username'] ?? '');
        $username = trim((string) ($_POST['username'] ?? ''));
        $userType = trim((string) ($_POST['user_type'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username !== '') {
            if ($password !== '') {
                $update = $pdo->prepare('UPDATE user SET User_Type = :user_type, Username = :username, Password = :password WHERE Username = :old_username');
                $update->execute([
                    'user_type' => $userType,
                    'username' => $username,
                    'password' => password_hash($password, PASSWORD_DEFAULT),
                    'old_username' => $oldUsername,
                ]);
            } else {
                $update = $pdo->prepare('UPDATE user SET User_Type = :user_type, Username = :username WHERE Username = :old_username');
                $update->execute([
                    'user_type' => $userType,
                    'username' => $username,
                    'old_username' => $oldUsername,
                ]);
            }

            if ($oldUsername === ($_SESSION['user']['username'] ?? '') && $username !== $oldUsername) {
                $_SESSION['user']['username'] = $username;
            }
        }
    }

    header('Location: dashboard.php');
    exit;
}

try {
    $companyAssetCount = (int) $pdo->query('SELECT COUNT(*) FROM company_asset')->fetchColumn();
    $activeAssetCount = (int) $pdo->query("SELECT COUNT(*) FROM company_asset WHERE LOWER(Status) = 'active'")->fetchColumn();
    $maintenanceAssetCount = (int) $pdo->query("SELECT COUNT(*) FROM company_asset WHERE LOWER(Status) = 'maintenance'")->fetchColumn();
    $employeeAssetCount = (int) $pdo->query('SELECT COUNT(*) FROM employee_asset')->fetchColumn();
    $companyAssets = $pdo->query('SELECT * FROM company_asset')->fetchAll();
    $employeeAssets = $pdo->query('SELECT * FROM employee_asset')->fetchAll();
    $accounts = $pdo->query('SELECT * FROM accounts')->fetchAll();
    $users = $pdo->query('SELECT User_Type, Username, Actions FROM user')->fetchAll();
    $wifiPasswords = $pdo->query('SELECT * FROM wifi_password')->fetchAll();
} catch (Throwable $exception) {
    $databaseError = $exception->getMessage();
    $companyAssetCount = $activeAssetCount = $maintenanceAssetCount = $employeeAssetCount = null;
    $companyAssets = [];
    $employeeAssets = [];
    $accounts = [];
    $users = [];
    $wifiPasswords = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Company Dashboard</title>
    <style>
        :root {
            --dark-blue: #18324a;
            --white: #ffffff;
            --gold: #c9a86a;
            --gold-light: #ead8ae;
            --text: #26384a;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: Arial, Helvetica, sans-serif;
            color: var(--text);
            background: var(--white);
        }

        .dashboard {
            display: grid;
            grid-template-columns: 20% 80%;
            min-height: 100vh;
        }

        .sidebar {
            background: var(--dark-blue);
            color: var(--white);
            padding: 32px 28px;
            display: flex;
            flex-direction: column;
            -webkit-tap-highlight-color: transparent;
        }

        .sidebar h1 {
            margin: 0 0 32px;
            font-size: 26px;
        }

        .sidebar-menu {
            border-top: 1px solid rgba(255, 255, 255, 0.25);
        }

        .menu-group {
            border-bottom: 1px solid rgba(255, 255, 255, 0.25);
        }

        .menu-group summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 0;
            background: transparent;
            color: var(--white);
            cursor: pointer;
            list-style: none;
            font-weight: bold;
            outline: none;
        }

        .menu-group,
        .menu-group summary,
        .menu-group summary:active,
        .menu-group summary:focus,
        .menu-group summary:focus-visible {
            background: transparent;
            color: var(--white);
        }

        .menu-group summary::-webkit-details-marker {
            display: none;
        }

        .sidebar-link {
            display: block;
            padding: 14px 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.25);
            color: var(--white);
            text-decoration: none;
            font-weight: bold;
        }

        .logout-button {
            margin-top: auto;
            padding: 12px 18px;
            border: 0;
            border-radius: 6px;
            background: #c9a86a;
            color: #18324a;
            font-weight: bold;
            cursor: pointer;
        }

        .menu-arrow {
            width: 0;
            height: 0;
            border-left: 5px solid transparent;
            border-right: 5px solid transparent;
            border-top: 7px solid var(--white);
            transition: transform 0.2s ease;
        }

        .menu-group[open] > summary .menu-arrow {
            transform: rotate(180deg);
        }

        .company-list,
        .company-assets {
            padding: 0 0 10px 16px;
        }

        .company-menu {
            border-top: 1px solid rgba(255, 255, 255, 0.18);
            background: transparent;
        }

        .company-menu summary {
            font-weight: normal;
        }

        .company-assets {
            margin: 0;
        }

        .asset-link {
            display: block;
            padding: 10px 12px;
            border-radius: 6px;
            background: #244761;
            color: var(--white);
            text-decoration: none;
        }

        .asset-link + .asset-link {
            margin-top: 6px;
        }

        .sidebar-menu .asset-link {
            margin: 0;
            padding: 14px 0;
            border-radius: 0;
            border-bottom: 1px solid rgba(255, 255, 255, 0.25);
            background: transparent;
            color: var(--white);
            font-weight: bold;
        }

        .sidebar-menu .asset-link + .asset-link {
            margin-top: 0;
        }

        .main-content {
            background: var(--white);
            padding: 48px 40px;
        }

        .main-content h2 {
            margin: 0 0 10px;
            color: var(--dark-blue);
            font-size: 32px;
        }

        .main-content p {
            margin: 0 0 28px;
            color: #687887;
        }

        .overview-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .overview-card {
            min-height: 120px;
            padding: 20px;
            border: 1px solid #e3e8ec;
            border-radius: 8px;
        }

        .overview-card strong {
            display: block;
            margin-top: 18px;
            color: var(--dark-blue);
            font-size: 28px;
        }

        .database-error {
            margin-bottom: 20px;
            padding: 12px 16px;
            border: 1px solid #dc3545;
            border-radius: 6px;
            background: #fff1f2;
            color: #842029;
        }

        .asset-table-section {
            margin-top: 36px;
        }

        .asset-table-section h2 {
            font-size: 24px;
        }

        .table-wrap {
            overflow-x: auto;
            border: 1px solid #dfe5ea;
            border-radius: 8px;
        }

        .asset-table {
            width: 100%;
            border-collapse: collapse;
            background: var(--white);
            font-size: 14px;
        }

        .asset-table th,
        .asset-table td {
            padding: 10px 12px;
            border-bottom: 1px solid #e8edf1;
            text-align: left;
            white-space: nowrap;
        }

        .asset-table th {
            background: #eef3f7;
            color: var(--dark-blue);
        }

        .asset-table tr:last-child td {
            border-bottom: 0;
        }

        body {
            background: #f4f6f8;
        }

        .dashboard {
            grid-template-columns: 240px minmax(0, 1fr);
            background: #f4f6f8;
        }

        .sidebar {
            position: relative;
            min-height: 100vh;
            padding: 28px 22px;
            background: linear-gradient(180deg, #18324a 0%, #10293f 100%);
            box-shadow: 8px 0 24px rgba(16, 41, 63, 0.16);
            z-index: 2;
        }

        .sidebar h1 {
            margin: 0 0 24px;
            padding-bottom: 18px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.18);
            font-size: 24px;
            letter-spacing: 0.02em;
        }

        .sidebar-menu {
            border-top: 0;
        }

        .sidebar-menu .asset-link,
        .sidebar-link {
            position: relative;
            margin: 2px 0;
            padding: 13px 14px;
            border: 0;
            border-radius: 8px;
            background: transparent;
            transition: color 180ms ease, background 180ms ease, transform 180ms ease;
        }

        .sidebar-menu .asset-link:hover,
        .sidebar-link:hover {
            background: rgba(255, 255, 255, 0.10);
            transform: translateX(4px);
        }

        .sidebar-menu .asset-link:active,
        .sidebar-link:active {
            transform: translateX(2px) scale(0.98);
        }

        .sidebar-menu .asset-link.active,
        .sidebar-link.active {
            background: #c9a86a;
            color: #18324a;
        }

        .logout-button {
            margin-top: auto;
            box-shadow: 0 8px 18px rgba(201, 168, 106, 0.22);
            transition: transform 180ms ease, box-shadow 180ms ease, filter 180ms ease;
        }

        .logout-button:hover {
            transform: translateY(-2px);
            box-shadow: 0 12px 24px rgba(201, 168, 106, 0.30);
            filter: brightness(1.05);
        }

        .logout-button:active {
            transform: translateY(0) scale(0.98);
        }

        .main-content {
            min-width: 0;
            padding: 42px 48px;
            background:
                radial-gradient(circle at 95% 5%, rgba(201, 168, 106, 0.12), transparent 24%),
                #f4f6f8;
        }

        .main-content h2 {
            font-size: 34px;
        }

        .overview-grid {
            grid-template-columns: repeat(4, minmax(150px, 1fr));
            gap: 18px;
        }

        .overview-card {
            min-height: 135px;
            border: 1px solid #e2e7ec;
            border-radius: 12px;
            background: var(--white);
            box-shadow: 0 8px 24px rgba(24, 50, 74, 0.07);
            transition: transform 200ms ease, box-shadow 200ms ease, border-color 200ms ease;
        }

        .overview-card:hover {
            transform: translateY(-5px);
            border-color: #c9a86a;
            box-shadow: 0 14px 30px rgba(24, 50, 74, 0.12);
        }

        .overview-card strong {
            font-size: 32px;
        }

        .asset-table-section {
            margin-top: 0;
        }

        .asset-table-section h2 {
            margin-bottom: 18px;
            color: var(--dark-blue);
        }

        .table-wrap {
            border: 0;
            border-radius: 12px;
            box-shadow: 0 10px 28px rgba(24, 50, 74, 0.10);
        }

        .asset-table th {
            padding: 13px 14px;
            background: #18324a;
            color: var(--white);
        }

        .asset-table td {
            padding: 13px 14px;
        }

        .asset-table tbody tr {
            transition: background 160ms ease;
        }

        .asset-table tbody tr:hover {
            background: #f7f2e7;
        }

        .view-enter {
            animation: viewEnter 300ms ease both;
        }

        @keyframes viewEnter {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        [hidden] {
            display: none !important;
        }

        @media (max-width: 900px) {
            .dashboard {
                grid-template-columns: 1fr;
            }

            .sidebar { min-height: auto; }
            .main-content { padding: 32px 24px; }
            .overview-grid { grid-template-columns: repeat(2, minmax(150px, 1fr)); }
        }

        @media (max-width: 520px) {
            .overview-grid { grid-template-columns: 1fr; }
            .main-content { padding: 28px 18px; }
        }
    </style>
</head>
<body>
    <div class="dashboard">
        <aside class="sidebar">
            <h1>Dashboard</h1>

            <nav class="sidebar-menu" aria-label="Asset menu">
                <a class="asset-link" href="#company-assets" data-view="company-assets">Company Asset</a>
                <a class="asset-link" href="#employee-assets" data-view="employee-assets">Employee Asset</a>
            </nav>
            <a class="sidebar-link" href="#accounts" data-view="accounts">Accounts</a>
            <a class="sidebar-link" href="#users" data-view="users">Users</a>
            <a class="sidebar-link" href="#wifi-password" data-view="wifi-password">Wifi Password</a>
            <a class="sidebar-link" href="#">IP Address</a>
            <button class="logout-button" type="button" onclick="window.location.href='logout.php'">Logout</button>
        </aside>

        <main class="main-content">
            <div id="overview-view">
                <h2>Overview</h2>
                <p>Company asset dashboard</p>

                <?php if ($databaseError !== null): ?>
                    <div class="database-error">
                        Database error: <?= htmlspecialchars($databaseError, ENT_QUOTES, 'UTF-8') ?>
                    </div>
                <?php endif; ?>

                <div class="overview-grid">
                    <section class="overview-card">
                        <span>Total Assets</span>
                        <strong><?= $companyAssetCount ?? 'Unavailable' ?></strong>
                    </section>
                    <section class="overview-card">
                        <span>Active</span>
                        <strong><?= $activeAssetCount ?? 'Unavailable' ?></strong>
                    </section>
                    <section class="overview-card">
                        <span>Maintenance</span>
                        <strong><?= $maintenanceAssetCount ?? 'Unavailable' ?></strong>
                    </section>
                    <section class="overview-card">
                        <span>Employee Assets</span>
                        <strong><?= $employeeAssetCount ?? 'Unavailable' ?></strong>
                    </section>
                </div>
            </div>

            <section class="asset-table-section" id="company-assets" hidden>
                <h2>Company Assets</h2>
                <div class="table-wrap">
                    <table class="asset-table">
                        <thead>
                            <tr>
                                <?php if (!empty($companyAssets)): ?>
                                    <?php foreach (array_keys($companyAssets[0]) as $column): ?>
                                        <th><?= htmlspecialchars($column, ENT_QUOTES, 'UTF-8') ?></th>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <th>Company_Type</th><th>Asset_Id</th><th>Device_Type</th><th>Serial_No</th>
                                    <th>Status</th><th>Conditions</th><th>Assigned_To</th><th>Actions</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($companyAssets)): ?>
                                <tr><td colspan="8">No company assets found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($companyAssets as $asset): ?>
                                    <tr>
                                        <?php foreach ($asset as $value): ?>
                                            <td><?= htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="asset-table-section" id="employee-assets" hidden>
                <h2>Employee Assets</h2>
                <div class="table-wrap">
                    <table class="asset-table">
                        <thead>
                            <tr>
                                <?php if (!empty($employeeAssets)): ?>
                                    <?php foreach (array_keys($employeeAssets[0]) as $column): ?>
                                        <th><?= htmlspecialchars($column, ENT_QUOTES, 'UTF-8') ?></th>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <th>Employee_Id</th><th>Employee_Name</th><th>Company_Type</th><th>Monitor</th>
                                    <th>Keyboard</th><th>Mouse</th><th>Headset</th><th>AVR</th><th>System_unit</th>
                                    <th>Printer</th><th>Scanner</th><th>Actions</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($employeeAssets)): ?>
                                <tr><td colspan="12">No employee assets found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($employeeAssets as $asset): ?>
                                    <tr>
                                        <?php foreach ($asset as $value): ?>
                                            <td><?= htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="asset-table-section" id="accounts" hidden>
                <h2>Accounts</h2>
                <div class="table-wrap">
                    <table class="asset-table">
                        <thead>
                            <tr>
                                <?php if (!empty($accounts)): ?>
                                    <?php foreach (array_keys($accounts[0]) as $column): ?>
                                        <th><?= htmlspecialchars($column, ENT_QUOTES, 'UTF-8') ?></th>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <th>Company_Type</th><th>Employee_Name</th><th>Account_Type</th>
                                    <th>Email</th><th>Password</th><th>Actions</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($accounts)): ?>
                                <tr><td colspan="6">No accounts found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($accounts as $account): ?>
                                    <tr>
                                        <?php foreach ($account as $value): ?>
                                            <td><?= htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="asset-table-section" id="users" hidden>
                <h2>Users</h2>
                <div class="table-wrap">
                    <table class="asset-table">
                        <thead>
                            <tr>
                                <th>User Type</th>
                                <th>Username</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr><td colspan="3">No users found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td><?= htmlspecialchars((string) $user['User_Type'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td><?= htmlspecialchars((string) $user['Username'], ENT_QUOTES, 'UTF-8') ?></td>
                                        <td>
                                            <details>
                                                <summary>Edit</summary>
                                                <form method="post" style="margin-top:8px;">
                                                    <input type="hidden" name="action" value="edit_user">
                                                    <input type="hidden" name="old_username" value="<?= htmlspecialchars((string) $user['Username'], ENT_QUOTES, 'UTF-8') ?>">
                                                    <input name="user_type" value="<?= htmlspecialchars((string) $user['User_Type'], ENT_QUOTES, 'UTF-8') ?>" aria-label="User type">
                                                    <input name="username" value="<?= htmlspecialchars((string) $user['Username'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Username">
                                                    <input name="password" type="password" placeholder="New password (optional)" aria-label="New password">
                                                    <button type="submit">Save</button>
                                                </form>
                                            </details>
                                            <form method="post" style="display:inline;">
                                                <input type="hidden" name="action" value="delete_user">
                                                <input type="hidden" name="username" value="<?= htmlspecialchars((string) $user['Username'], ENT_QUOTES, 'UTF-8') ?>">
                                                <button type="submit" onclick="return confirm('Delete this user?')">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="asset-table-section" id="wifi-password" hidden>
                <h2>Wifi Password</h2>
                <div class="table-wrap">
                    <table class="asset-table">
                        <thead>
                            <tr>
                                <?php if (!empty($wifiPasswords)): ?>
                                    <?php foreach (array_keys($wifiPasswords[0]) as $column): ?>
                                        <th><?= htmlspecialchars($column, ENT_QUOTES, 'UTF-8') ?></th>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <th>Company_Type</th><th>Unit</th><th>Router</th><th>IP</th><th>Public_IP</th>
                                    <th>Admin_Password</th><th>Subnet_Mask</th><th>Gateway</th><th>DNS1</th><th>DNS2</th>
                                    <th>SSID</th><th>Password</th><th>Actions</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($wifiPasswords)): ?>
                                <tr><td colspan="13">No Wi-Fi records found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($wifiPasswords as $wifi): ?>
                                    <tr>
                                        <?php foreach ($wifi as $value): ?>
                                            <td><?= htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8') ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>

    </div>
    <script>
        const overviewView = document.getElementById('overview-view');
        const companyTable = document.getElementById('company-assets');
        const employeeTable = document.getElementById('employee-assets');
        const accountsTable = document.getElementById('accounts');
        const usersTable = document.getElementById('users');
        const wifiPasswordTable = document.getElementById('wifi-password');
        const sidebarLinks = Array.from(document.querySelectorAll('[data-view], .sidebar-link'));

        function setOnlyActiveLink(selectedLink) {
            sidebarLinks.forEach((item) => item.classList.remove('active'));
            selectedLink.classList.add('active');
        }

        document.querySelectorAll('[data-view]').forEach((link) => {
            link.addEventListener('click', (event) => {
                event.preventDefault();
                const selectedView = link.dataset.view;
                const targetView = {
                    'company-assets': companyTable,
                    'employee-assets': employeeTable,
                    'accounts': accountsTable,
                    'users': usersTable,
                    'wifi-password': wifiPasswordTable
                }[selectedView];

                overviewView.hidden = true;
                companyTable.hidden = selectedView !== 'company-assets';
                employeeTable.hidden = selectedView !== 'employee-assets';
                accountsTable.hidden = selectedView !== 'accounts';
                usersTable.hidden = selectedView !== 'users';
                wifiPasswordTable.hidden = selectedView !== 'wifi-password';
                setOnlyActiveLink(link);

                targetView.classList.remove('view-enter');
                void targetView.offsetWidth;
                targetView.classList.add('view-enter');
            });
        });

        document.querySelectorAll('.sidebar-link:not([data-view])').forEach((link) => {
            link.addEventListener('click', (event) => {
                event.preventDefault();
                setOnlyActiveLink(link);
            });
        });
    </script>
</body>
</html>