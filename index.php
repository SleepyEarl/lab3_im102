<?php
require_once 'auth.php';
require_once 'config.php';
requireLogin();

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$category = isset($_GET['category']) ? trim($_GET['category']) : '';

$categories = $conn->query("SELECT id, name FROM categories ORDER BY name");

$where = "WHERE 1=1";
if ($search !== '') {
    $where .= " AND (p.name LIKE '%" . $conn->real_escape_string($search) . "%')";
}
if ($category !== '') {
    $where .= " AND c.id = '" . $conn->real_escape_string($category) . "'";
}

$sql = "SELECT 
            p.id AS product_id,
            p.name AS product_name,
            p.price,
            p.stock,
            p.created_at,
            c.name AS category_name,
            s.name AS supplier_name
        FROM products p
        INNER JOIN categories c ON p.category_id = c.id
        INNER JOIN suppliers s ON p.supplier_id = s.id
        $where
        ORDER BY p.id ASC";

$result = $conn->query($sql);

$stats_sql = "SELECT 
                COUNT(p.id) as total_products,
                IFNULL(SUM(p.stock), 0) as total_stock,
                IFNULL(SUM(p.price * p.stock), 0) as total_value,
                IFNULL(SUM(IF(p.stock >= 20, 1, 0)), 0) as instock_count,
                IFNULL(SUM(IF(p.stock < 20 AND p.stock > 0, 1, 0)), 0) as low_stock_count,
                IFNULL(SUM(IF(p.stock = 0, 1, 0)), 0) as out_stock_count
            FROM products p
            INNER JOIN categories c ON p.category_id = c.id
            INNER JOIN suppliers s ON p.supplier_id = s.id
            $where";

$stats_result = $conn->query($stats_sql);
$stats = $stats_result ? $stats_result->fetch_assoc() : [
    'total_products' => 0,
    'total_stock' => 0,
    'total_value' => 0,
    'instock_count' => 0,
    'low_stock_count' => 0,
    'out_stock_count' => 0
];

$total_p = (int)$stats['total_products'];
$pct_instock = $total_p > 0 ? ((int)$stats['instock_count'] / $total_p) * 100 : 0;
$pct_low = $total_p > 0 ? ((int)$stats['low_stock_count'] / $total_p) * 100 : 0;
$pct_out = $total_p > 0 ? ((int)$stats['out_stock_count'] / $total_p) * 100 : 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>IM102 LAB 2 - Inventory</title>
    <style>
        .page-header-title {
            font-size: 28px;
            font-weight: 700;
            color: #111827;
            margin: 0 0 32px 0;
        }

        .dashboard-summary-widget {
            background-color: #FFFFFF;
            border-radius: 16px;
            padding: 32px;
            display: flex;
            align-items: center;
            gap: 64px;
            margin-bottom: 32px;
            border: 1px solid #E5E7EB;
        }

        .metric-block {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .metric-title {
            font-size: 15px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #6B7280;
            font-weight: 700;
        }

        .metric-display-val {
            font-size: 32px;
            font-weight: 800;
            color: #111827;
            letter-spacing: -1px;
            margin: 0;
        }

        .metric-sub-count {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 20px;
            font-weight: 700;
            color: #111827;
        }

        .status-progress-track {
            display: flex;
            height: 6px;
            width: 240px;
            background-color: #E5E7EB;
            border-radius: 3px;
            overflow: hidden;
            margin-top: 12px;
            margin-bottom: 12px;
        }

        .segment-instock { background-color: #10B981; }
        .segment-low { background-color: #FFDA62; }
        .segment-out { background-color: #c9511a; }

        .status-legend-group {
            display: flex;
            gap: 16px;
            font-size: 12px;
            color: #6B7280; 
            font-weight: 600;
        }

        .legend-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .dot-indicator {
            width: 8px;
            height: 8px;
            border-radius: 50%;
        }

        .search-action-toolbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            gap: 16px;
        }

        .filter-form {
            display: flex;
            align-items: center;
            gap: 12px;
            background-color: #FFFFFF;
            padding: 6px 12px;
            border-radius: 10px;
            border: 1px solid #E5E7EB;
        }

        .search-input, .category-select {
            border: none;
            outline: none;
            background: transparent;
            font-size: 14px;
            color: #111827;
            padding: 6px 8px;
        }

        .search-input { width: 220px; border-right: 1px solid #E5E7EB; }

        .toolbar-btn-group {
            display: flex;
            gap: 12px;
        }

        .filter-btn {
            background-color: #111827;
            color: #FFFFFF;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s;
        }

        .filter-btn:hover { background-color: #1F2937; }

        .reset-btn {
            background-color: #FFFFFF;
            color: #374151;
            border: 1px solid #D1D5DB;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            text-decoration: none;
            display: inline-block;
            transition: all 0.2s;
        }

        .reset-btn:hover { background-color: #F9FAFB; }

        .table-container {
            background: #FFFFFF;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid #E5E7EB;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 16px 24px;
            text-align: left;
            border-bottom: 1px solid #F3F4F6;
            font-size: 14px;
        }

        th {
            background-color: #FAFAFA;
            color: #4B5563;
            font-weight: 700;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tr:hover { background-color: #FAFAFA; }

        .product-meta-title {
            font-weight: 600;
            color: #111827;
        }

        .product-meta-sub {
            font-size: 12px;
            color: #6B7280;
            margin-top: 2px;
        }

        .stock-pill-badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 700;
            background-color: #E0F2FE;
            color: #0369A1;
        }

        tr.low-stock-highlight .stock-pill-badge {
            background-color: var(--powder-petal);
            color: var(--terracotta);
        }

        .action-edit {
            color: #2563EB;
            text-decoration: none;
            font-weight: 600;
            margin-right: 8px;
        }

        .action-delete {
            color: #DC2626;
            text-decoration: none;
            font-weight: 600;
        }
    </style>
</head>
<body>

    <?php include 'navbar.php'; ?>

    <div class="main-container">
        <h1 class="page-header-title">Stocks</h1>

        <div class="dashboard-summary-widget">
            <div class="metric-block">
                <span class="metric-title">Total Asset Value</span>
                <h2 class="metric-display-val">₱<?= number_format((float)$stats['total_value'], 2) ?></h2>
            </div>
            
            <div class="metric-block">
                <div class="metric-sub-count">
                    <span><?= (int)$stats['total_products'] ?></span>
                    <span style="color: #6B7280; font-weight: 500; font-size: 12px; text-transform: uppercase;">Products</span>
                </div>
                
                <div class="status-progress-track">
                    <div class="segment-instock" style="width: <?= $pct_instock ?>%"></div>
                    <div class="segment-low" style="width: <?= $pct_low ?>%"></div>
                    <div class="segment-out" style="width: <?= $pct_out ?>%"></div>
                </div>

                <div class="status-legend-group">
                    <div class="legend-item">
                        <span class="dot-indicator segment-instock"></span>
                        <span>In stock: <?= (int)$stats['instock_count'] ?></span>
                    </div>
                    <div class="legend-item">
                        <span class="dot-indicator segment-low"></span>
                        <span>Low stock: <?= (int)$stats['low_stock_count'] ?></span>
                    </div>
                    <div class="legend-item">
                        <span class="dot-indicator segment-out"></span>
                        <span>Out of stock: <?= (int)$stats['out_stock_count'] ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="search-action-toolbar">
            <form method="GET" action="index.php" class="filter-form">
                <input type="text" id="search" name="search" placeholder="Search products..." value="<?= htmlspecialchars($search) ?>" class="search-input">
                <select id="category" name="category" class="category-select">
                    <option value="">All Categories</option>
                    <?php if ($categories): ?>
                        <?php $categories->data_seek(0); ?>
                        <?php while ($c = $categories->fetch_assoc()): ?>
                            <option value="<?= $c['id'] ?>" <?= ($category === (string)$c['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($c['name']) ?>
                            </option>
                        <?php endwhile; ?>
                    <?php endif; ?>
                </select>
            </form>

            <div class="toolbar-btn-group">
                <button type="button" onclick="document.querySelector('.filter-form').submit();" class="filter-btn">Filters</button>
                <a href="index.php" class="reset-btn">Clear</a>
            </div>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>Product Details</th>
                        <th>Category</th>
                        <th>Supplier</th>
                        <th>Price</th>
                        <th>Stocks Status</th>
                        <th>Created At</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if ($result && $result->num_rows > 0) {
                        while ($row = $result->fetch_assoc()) {
                            $is_low = ($row["stock"] < 20);
                            $low_stock_class = $is_low ? 'low-stock-highlight' : '';

                            echo "<tr class='$low_stock_class'>";
                            echo "<td>";
                            echo "<div class='product-meta-title'>" . htmlspecialchars($row["product_name"]) . "</div>";
                            echo "<div class='product-meta-sub'>ID: " . (int)$row["product_id"] . "</div>";
                            echo "</td>";
                            echo "<td>" . htmlspecialchars($row["category_name"]) . "</td>";
                            echo "<td>" . htmlspecialchars($row["supplier_name"]) . "</td>";
                            echo "<td style='font-weight: 600; color: #111827;'>₱" . number_format((float)$row["price"], 2) . "</td>";
                            echo "<td><span class='stock-pill-badge'>" . (int)$row["stock"] . " items</span></td>";
                            echo "<td style='color: #6B7280; font-size: 13px;'>" . htmlspecialchars($row["created_at"]) . "</td>";
                            echo "<td>";
                            echo "<a href='edit.php?id=" . (int)$row["product_id"] . "' class='action-edit'>Edit</a>";
                            echo "<a href='delete.php?id=" . (int)$row["product_id"] . "' class='action-delete' onclick='return confirm(\"Are you sure you want to delete this item?\");'>Delete</a>";
                            echo "</td>";
                            echo "</tr>";
                        }
                    } else {
                        echo "<tr><td colspan='7' style='text-align: center; color: #6B7280;'>No products match your search details.</td></tr>";
                    }
                    $conn->close();
                    ?>
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>