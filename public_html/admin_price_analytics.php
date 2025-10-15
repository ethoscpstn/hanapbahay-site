<?php
session_start();
require 'mysql_connect.php';

// Only admin can access
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: LoginModule.php");
    exit();
}

// Fetch all approved listings with ML predictions
$stmt = $conn->prepare("
    SELECT id, title, address, price, capacity, bedroom, unit_sqm, kitchen, kitchen_type,
           gender_specific, pets, created_at, is_available
    FROM tblistings
    WHERE is_verified = 1 AND is_archived = 0
    ORDER BY created_at DESC
");
$stmt->execute();
$result = $stmt->get_result();
$listings = [];
$price_data = [];
$location_stats = [];
$property_type_stats = [];
$total_listings = 0;
$total_overpriced = 0;
$total_underpriced = 0;
$total_fair = 0;

// Environment detection
$is_localhost = ($_SERVER['HTTP_HOST'] === 'localhost' || $_SERVER['HTTP_HOST'] === '127.0.0.1');
$api_url = $is_localhost
    ? 'http://localhost/public_html/api/ml_suggest_price.php'
    : 'https://' . $_SERVER['HTTP_HOST'] . '/api/ml_suggest_price.php';

while ($row = $result->fetch_assoc()) {
    // Derive property type from title
    $title_lower = strtolower($row['title']);
    if (strpos($title_lower, 'studio') !== false) {
        $property_type = 'Studio';
    } elseif (strpos($title_lower, 'apartment') !== false) {
        $property_type = 'Apartment';
    } elseif (strpos($title_lower, 'condo') !== false) {
        $property_type = 'Condo';
    } elseif (strpos($title_lower, 'house') !== false) {
        $property_type = 'House';
    } elseif (strpos($title_lower, 'room') !== false) {
        $property_type = 'Room';
    } else {
        $property_type = 'Apartment';
    }

    // Prepare ML input
    $ml_input = [
        'Capacity' => (int)$row['capacity'],
        'Bedroom' => (int)($row['bedroom'] ?? 1),
        'unit_sqm' => (float)($row['unit_sqm'] ?? 20),
        'cap_per_bedroom' => (int)$row['capacity'] / max(1, (int)($row['bedroom'] ?? 1)),
        'Type' => $property_type,
        'Kitchen' => ($row['kitchen'] ?? 'Yes'),
        'Kitchen type' => ($row['kitchen_type'] ?? 'Private'),
        'Gender specific' => ($row['gender_specific'] ?? 'Mixed'),
        'Pets' => ($row['pets'] ?? 'Allowed'),
        'Location' => 'Quezon City'
    ];

    // Call ML API
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $api_url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode(['inputs' => [$ml_input]]));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $ml_response = curl_exec($ch);
    curl_close($ch);

    $ml_prediction = null;
    if ($ml_response) {
        $ml_data = json_decode($ml_response, true);
        if (isset($ml_data['prediction'])) {
            $ml_prediction = $ml_data['prediction'];
        }
    }

    $actual_price = (float)$row['price'];
    $row['ml_prediction'] = $ml_prediction;
    $row['property_type'] = $property_type;

    if ($ml_prediction) {
        $diff_percent = (($actual_price - $ml_prediction) / $ml_prediction) * 100;
        $row['diff_percent'] = $diff_percent;

        // Categorize pricing
        if ($diff_percent > 10) {
            $row['price_category'] = 'overpriced';
            $total_overpriced++;
        } elseif ($diff_percent < -10) {
            $row['price_category'] = 'underpriced';
            $total_underpriced++;
        } else {
            $row['price_category'] = 'fair';
            $total_fair++;
        }

        // Aggregate stats by property type
        if (!isset($property_type_stats[$property_type])) {
            $property_type_stats[$property_type] = [
                'count' => 0,
                'total_actual' => 0,
                'total_predicted' => 0
            ];
        }
        $property_type_stats[$property_type]['count']++;
        $property_type_stats[$property_type]['total_actual'] += $actual_price;
        $property_type_stats[$property_type]['total_predicted'] += $ml_prediction;

        $total_listings++;
    }

    $listings[] = $row;
}
$stmt->close();

// Calculate averages for property types
foreach ($property_type_stats as $type => &$stats) {
    $stats['avg_actual'] = $stats['count'] > 0 ? $stats['total_actual'] / $stats['count'] : 0;
    $stats['avg_predicted'] = $stats['count'] > 0 ? $stats['total_predicted'] / $stats['count'] : 0;
}

// Overall statistics
$overall_avg_actual = 0;
$overall_avg_predicted = 0;
$count = 0;
foreach ($listings as $listing) {
    if ($listing['ml_prediction']) {
        $overall_avg_actual += (float)$listing['price'];
        $overall_avg_predicted += $listing['ml_prediction'];
        $count++;
    }
}
$overall_avg_actual = $count > 0 ? $overall_avg_actual / $count : 0;
$overall_avg_predicted = $count > 0 ? $overall_avg_predicted / $count : 0;

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Price Analytics - Admin Dashboard</title>
      <link rel="icon" type="image/png" sizes="16x16" href="Assets/HanapBahayTablogo.png?v=2">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        body { background: #f7f7fb; }
        .topbar { background: #8B4513; color: #fff; }
        .stat-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            border-left: 4px solid #8B4513;
        }
        .chart-container {
            background: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            position: relative;
            height: 400px;
        }
        .metric-box {
            text-align: center;
            padding: 15px;
            border-radius: 8px;
            background: #f8f9fa;
        }
        .metric-value {
            font-size: 2rem;
            font-weight: bold;
            color: #8B4513;
        }
        .metric-label {
            font-size: 0.9rem;
            color: #6c757d;
            margin-top: 5px;
        }
    </style>
</head>
<body>
    <!-- Top Navigation -->
    <nav class="topbar py-2">
        <div class="container-fluid d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-3">
                <img src="Assets/Logo1.png" class="logo" alt="HanapBahay" style="height:42px;">
                <strong>Admin - Price Analytics</strong>
            </div>
            <div class="d-flex gap-2">
                <a href="admin_listings.php" class="btn btn-sm btn-outline-light">
                    <i class="bi bi-building"></i> Manage Listings
                </a>
                <a href="admin_transactions.php" class="btn btn-sm btn-outline-light">
                    <i class="bi bi-receipt"></i> Transactions
                </a>
                <a href="logout.php" class="btn btn-sm btn-outline-light">Logout</a>
            </div>
        </div>
    </nav>

    <main class="container-fluid py-4">
        <h3 class="mb-4"><i class="bi bi-graph-up-arrow"></i> Rental Price Analytics Dashboard</h3>

        <!-- Overall Statistics -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="metric-box">
                        <div class="metric-value"><?= $total_listings ?></div>
                        <div class="metric-label">Total Listings Analyzed</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="metric-box">
                        <div class="metric-value text-success"><?= $total_underpriced ?></div>
                        <div class="metric-label">Below Market (>10%)</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="metric-box">
                        <div class="metric-value text-info"><?= $total_fair ?></div>
                        <div class="metric-label">Fair Pricing (±10%)</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="metric-box">
                        <div class="metric-value text-warning"><?= $total_overpriced ?></div>
                        <div class="metric-label">Above Market (>10%)</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Market Overview -->
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="chart-container">
                    <h5 class="mb-3"><i class="bi bi-pie-chart"></i> Price Distribution</h5>
                    <div style="position: relative; height: 300px;">
                        <canvas id="priceDistributionChart"></canvas>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="chart-container">
                    <h5 class="mb-3"><i class="bi bi-bar-chart"></i> Average Prices by Property Type</h5>
                    <div style="position: relative; height: 300px;">
                        <canvas id="propertyTypeChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Overall Market Comparison -->
        <div class="row g-3 mb-4">
            <div class="col-12">
                <div class="chart-container">
                    <h5 class="mb-3"><i class="bi bi-graph-up"></i> Overall Market Analysis</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="metric-box">
                                <div class="metric-label">Average Listed Price</div>
                                <div class="metric-value">₱<?= number_format($overall_avg_actual, 2) ?></div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="metric-box">
                                <div class="metric-label">Average ML Predicted Price</div>
                                <div class="metric-value text-primary">₱<?= number_format($overall_avg_predicted, 2) ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="mt-3">
                        <small class="text-muted">
                            <i class="bi bi-info-circle"></i>
                            Market variance: <?= $overall_avg_predicted > 0 ? number_format((($overall_avg_actual - $overall_avg_predicted) / $overall_avg_predicted) * 100, 1) : 0 ?>%
                        </small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Detailed Property Type Breakdown -->
        <div class="chart-container">
            <h5 class="mb-3"><i class="bi bi-list-ul"></i> Property Type Breakdown</h5>
            <div class="table-responsive">
                <table class="table table-striped table-hover">
                    <thead class="table-dark">
                        <tr>
                            <th>Property Type</th>
                            <th>Count</th>
                            <th>Avg Listed Price</th>
                            <th>Avg ML Predicted</th>
                            <th>Variance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($property_type_stats as $type => $stats): ?>
                            <?php
                            $variance = $stats['avg_predicted'] > 0
                                ? (($stats['avg_actual'] - $stats['avg_predicted']) / $stats['avg_predicted']) * 100
                                : 0;
                            $variance_class = $variance > 10 ? 'text-warning' : ($variance < -10 ? 'text-success' : 'text-info');
                            ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($type) ?></strong></td>
                                <td><?= $stats['count'] ?></td>
                                <td>₱<?= number_format($stats['avg_actual'], 2) ?></td>
                                <td>₱<?= number_format($stats['avg_predicted'], 2) ?></td>
                                <td class="<?= $variance_class ?>">
                                    <strong><?= $variance > 0 ? '+' : '' ?><?= number_format($variance, 1) ?>%</strong>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Listings with Pricing Analysis -->
        <div class="chart-container">
            <h5 class="mb-3"><i class="bi bi-clock-history"></i> Recent Listings Analysis</h5>
            <div class="table-responsive">
                <table class="table table-sm table-hover">
                    <thead class="table-light">
                        <tr>
                            <th>Title</th>
                            <th>Listed Price</th>
                            <th>ML Predicted</th>
                            <th>Difference</th>
                            <th>Status</th>
                            <th>Created</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $recent = array_slice($listings, 0, 20);
                        foreach ($recent as $listing):
                            if (!$listing['ml_prediction']) continue;
                            $badge_class = $listing['price_category'] === 'overpriced' ? 'warning' : ($listing['price_category'] === 'underpriced' ? 'success' : 'info');
                            $badge_text = $listing['price_category'] === 'overpriced' ? 'Above Market' : ($listing['price_category'] === 'underpriced' ? 'Below Market' : 'Fair Price');
                        ?>
                            <tr>
                                <td>
                                    <div class="text-truncate" style="max-width: 250px;" title="<?= htmlspecialchars($listing['title']) ?>">
                                        <?= htmlspecialchars($listing['title']) ?>
                                    </div>
                                    <small class="text-muted"><?= htmlspecialchars($listing['property_type']) ?></small>
                                </td>
                                <td><strong>₱<?= number_format($listing['price'], 2) ?></strong></td>
                                <td class="text-primary">₱<?= number_format($listing['ml_prediction'], 2) ?></td>
                                <td>
                                    <span class="badge bg-<?= $badge_class ?>">
                                        <?= $listing['diff_percent'] > 0 ? '+' : '' ?><?= number_format($listing['diff_percent'], 1) ?>%
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-<?= $badge_class ?>"><?= $badge_text ?></span>
                                </td>
                                <td><small><?= date('M d, Y', strtotime($listing['created_at'])) ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Price Distribution Pie Chart
        const priceDistCtx = document.getElementById('priceDistributionChart');
        if (priceDistCtx) {
            new Chart(priceDistCtx, {
                type: 'pie',
                data: {
                    labels: ['Below Market', 'Fair Price', 'Above Market'],
                    datasets: [{
                        data: [<?= $total_underpriced ?>, <?= $total_fair ?>, <?= $total_overpriced ?>],
                        backgroundColor: ['#28a745', '#17a2b8', '#ffc107']
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 10,
                                font: {
                                    size: 12
                                }
                            }
                        }
                    }
                }
            });
        }

        // Property Type Bar Chart
        const propertyTypeCtx = document.getElementById('propertyTypeChart');
        if (propertyTypeCtx) {
            new Chart(propertyTypeCtx, {
                type: 'bar',
                data: {
                    labels: [<?php foreach (array_keys($property_type_stats) as $type) echo "'$type',"; ?>],
                    datasets: [
                        {
                            label: 'Listed Price',
                            data: [<?php foreach ($property_type_stats as $stats) echo $stats['avg_actual'] . ','; ?>],
                            backgroundColor: '#8B4513',
                            borderWidth: 0
                        },
                        {
                            label: 'ML Predicted',
                            data: [<?php foreach ($property_type_stats as $stats) echo $stats['avg_predicted'] . ','; ?>],
                            backgroundColor: '#007bff',
                            borderWidth: 0
                        }
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                padding: 10,
                                font: {
                                    size: 12
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function(value) {
                                    return '₱' + value.toLocaleString();
                                }
                            },
                            grid: {
                                display: true,
                                color: 'rgba(0, 0, 0, 0.05)'
                            }
                        },
                        x: {
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });
        }
    </script>
</body>
</html>
