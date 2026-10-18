<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../models/Content.php';

$query = trim($_GET['q'] ?? '');
$categoryId = !empty($_GET['category_id']) ? (int)$_GET['category_id'] : null;
$categoryName = trim($_GET['category'] ?? '');
$genre = trim($_GET['genre'] ?? '');
$genresParam = $_GET['genres'] ?? null;
$genres = is_array($genresParam) ? $genresParam : (!empty($genre) ? explode(',', $genre) : []);
$limit = !empty($_GET['limit']) ? (int)$_GET['limit'] : 1000;

$filters = [
    'query' => $query,
    'category_id' => $categoryId,
    'category_name' => $categoryName,
    'genre' => $genre,
    'genres' => $genres,
    'limit' => $limit
];

$results = Content::getAll($filters);

sendResponse('success', [
    'query' => $query,
    'total' => count($results),
    'items' => $results
], 'Search completed.');
