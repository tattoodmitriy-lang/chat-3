<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/database.php';

$db = Database::getInstance()->getConnection();

$title = "Реєстр сертифікованих | DERMASAFE";

// Обробка пошуку
$search = $_GET['search'] ?? '';
$type = $_GET['type'] ?? 'all';
$city = $_GET['city'] ?? '';

// Параметри пагінації
$page = max(1, intval($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

// Формуємо запит
$query = "SELECT SQL_CALC_FOUND_ROWS 
            r.*,
            c.issued_at,
            c.certificate_number
          FROM registry r
          JOIN certificates c ON r.certificate_id = c.id
          WHERE r.status = 'valid'";
          
$params = [];

if (!empty($search)) {
    $query .= " AND (r.display_name LIKE ? OR r.city LIKE ? OR c.certificate_number LIKE ?)";
    $searchTerm = "%{$search}%";
    $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
}

if ($type !== 'all') {
    $query .= " AND r.type = ?";
    $params[] = $type;
}

if (!empty($city)) {
    $query .= " AND r.city = ?";
    $params[] = $city;
}

$query .= " ORDER BY r.created_at DESC LIMIT ? OFFSET ?";
$params[] = $perPage;
$params[] = $offset;

$stmt = $db->prepare($query);
$stmt->execute($params);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Загальна кількість результатів
$totalStmt = $db->query("SELECT FOUND_ROWS() as total");
$total = $totalStmt->fetch(PDO::FETCH_ASSOC)['total'];
$totalPages = ceil($total / $perPage);

// Отримуємо список міст для фільтра
$citiesQuery = "SELECT DISTINCT city FROM registry WHERE city IS NOT NULL AND city != '' ORDER BY city";
$citiesStmt = $db->query($citiesQuery);
$cities = $citiesStmt->fetchAll(PDO::FETCH_COLUMN);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container">
    <div class="row">
        <div class="col-md-12">
            <h1 class="page-title">Реєстр сертифікованих</h1>
            <p class="lead">Офіційний публічний реєстр тату-майстрів та студій, сертифікованих системою DERMASAFE</p>
        </div>
    </div>
    
    <!-- Пошук та фільтри -->
    <div class="card mb-4">
        <div class="card-body">
            <form method="GET" action="" class="row g-3">
                <div class="col-md-6">
                    <label for="search" class="form-label">Пошук за ПІБ, назвою студії або номером сертифіката:</label>
                    <div class="input-group">
                        <input type="text" class="form-control" id="search" name="search" 
                               value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Введіть для пошуку...">
                        <button class="btn btn-primary" type="submit">
                            <i class="fas fa-search"></i> Пошук
                        </button>
                    </div>
                </div>
                
                <div class="col-md-3">
                    <label for="type" class="form-label">Тип сертифікації:</label>
                    <select class="form-select" id="type" name="type">
                        <option value="all" <?php echo $type === 'all' ? 'selected' : ''; ?>>Всі</option>
                        <option value="master" <?php echo $type === 'master' ? 'selected' : ''; ?>>Тату-майстер</option>
                        <option value="studio" <?php echo $type === 'studio' ? 'selected' : ''; ?>>Тату-студія</option>
                    </select>
                </div>
                
                <div class="col-md-3">
                    <label for="city" class="form-label">Місто:</label>
                    <select class="form-select" id="city" name="city">
                        <option value="">Всі міста</option>
                        <?php foreach ($cities as $cityName): ?>
                            <option value="<?php echo htmlspecialchars($cityName); ?>" 
                                    <?php echo $city === $cityName ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($cityName); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="col-12">
                    <div class="d-flex justify-content-between">
                        <div>
                            <a href="/registry.php" class="btn btn-outline-secondary btn-sm">
                                Скинути фільтри
                            </a>
                        </div>
                        <div>
                            <span class="text-muted">
                                Знайдено: <strong><?php echo $total; ?></strong> записів
                            </span>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Результати пошуку -->
    <div class="card">
        <div class="card-header">
            <h5 class="mb-0">Сертифіковані спеціалісти та студії</h5>
        </div>
        <div class="card-body">
            <?php if (empty($results)): ?>
                <div class="text-center py-5">
                    <i class="fas fa-search fa-3x text-muted mb-3"></i>
                    <h4>Нічого не знайдено</h4>
                    <p class="text-muted">Спробуйте змінити параметри пошуку</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>Тип</th>
                                <th>ПІБ / Назва студії</th>
                                <th>Місто / Країна</th>
                                <th>Номер сертифіката</th>
                                <th>Дата видачі</th>
                                <th>Статус</th>
                                <th>Дії</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($results as $row): ?>
                            <tr>
                                <td>
                                    <?php if ($row['type'] === 'master'): ?>
                                        <span class="badge bg-primary">Майстер</span>
                                    <?php else: ?>
                                        <span class="badge bg-info">Студія</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['display_name']); ?></strong>
                                </td>
                                <td>
                                    <?php echo htmlspecialchars($row['city']); ?>
                                    <?php if (!empty($row['country'])): ?>
                                        <br><small class="text-muted"><?php echo htmlspecialchars($row['country']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <code><?php echo htmlspecialchars($row['certificate_number']); ?></code>
                                </td>
                                <td>
                                    <?php echo date('d.m.Y', strtotime($row['issued_at'])); ?>
                                </td>
                                <td>
                                    <?php if ($row['status'] === 'valid'): ?>
                                        <span class="badge bg-success">Дійсний</span>
                                    <?php elseif ($row['status'] === 'suspended'): ?>
                                        <span class="badge bg-warning">Призупинений</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Анульований</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a href="/verify/<?php echo $row['certificate_number']; ?>" 
                                       class="btn btn-sm btn-outline-primary" target="_blank">
                                        <i class="fas fa-qrcode"></i> Перевірити
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Пагінація -->
                <?php if ($totalPages > 1): ?>
                <nav aria-label="Навігація по сторінках" class="mt-4">
                    <ul class="pagination justify-content-center">
                        <?php if ($page > 1): ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php 
                        $startPage = max(1, $page - 2);
                        $endPage = min($totalPages, $page + 2);
                        
                        for ($p = $startPage; $p <= $endPage; $p++): 
                        ?>
                        <li class="page-item <?php echo $p == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $p])); ?>">
                                <?php echo $p; ?>
                            </a>
                        </li>
                        <?php endfor; ?>
                        
                        <?php if ($page < $totalPages): ?>
                        <li class="page-item">
                            <a class="page-link" href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </nav>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    
    <!-- Інформаційний блок -->
    <div class="row mt-4">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Про реєстр</h5>
                </div>
                <div class="card-body">
                    <p>Цей реєстр містить інформацію про тату-майстрів та студії, які успішно пройшли сертифікацію в системі DERMASAFE.</p>
                    <p>Кожен запис підтверджується унікальним сертифікатом з QR-кодом для онлайн-перевірки.</p>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Як перевірити сертифікат?</h5>
                </div>
                <div class="card-body">
                    <ol class="mb-0">
                        <li>Знайдіть спеціаліста в реєстрі</li>
                        <li>Натисніть кнопку "Перевірити"</li>
                        <li>Скануйте QR-код або введіть номер сертифіката</li>
                        <li>Переконайтесь, що статус "Дійсний"</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.page-title {
    color: #42947b;
    border-bottom: 2px solid #42947b;
    padding-bottom: 10px;
    margin-bottom: 20px;
}
.table th {
    background-color: #f8f9fa;
    border-bottom: 2px solid #dee2e6;
}
.badge {
    font-size: 0.85em;
    padding: 0.4em 0.8em;
}
</style>

<?php require_once __DIR__ . '/includes/footer.php'; ?>