<?php
header('Location: /walk-desk/morning.php' . (isset($_GET['sort']) ? '?sort=' . urlencode((string)$_GET['sort']) : ''), true, 301); exit;
