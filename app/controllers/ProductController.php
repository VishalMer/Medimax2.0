<?php
class ProductController extends Controller {

    /**
     * Normalize a user search string into phrase, tokens, compact form, and SKU shorthand.
     */
    private function normalizeSearchQuery(string $raw): array {
        $cleaned = trim((string)preg_replace('/\s+/u', ' ', $raw));
        if (mb_strlen($cleaned) > 120) {
            $cleaned = mb_substr($cleaned, 0, 120);
        }

        $lower = mb_strtolower($cleaned);
        $rawTokens = $lower !== '' ? preg_split('/[\s,\/]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY) : [];
        $tokens = [];
        foreach ($rawTokens as $tok) {
            $tok = trim($tok);
            if ($tok !== '' && !in_array($tok, $tokens, true)) {
                $tokens[] = $tok;
            }
            if (count($tokens) >= 6) {
                break;
            }
        }

        $compact = (string)preg_replace('/[^a-z0-9]/i', '', $lower);
        $skuNormalized = '';
        if (preg_match('/^mm[-_\s]*0*(\d+)$/i', $cleaned, $m)) {
            $skuNormalized = 'mm' . str_pad($m[1], 3, '0', STR_PAD_LEFT);
        }

        return [
            'raw'           => $cleaned,
            'lower'         => $lower,
            'tokens'        => $tokens,
            'compact'       => $compact,
            'skuNormalized' => $skuNormalized,
        ];
    }

    /**
     * Score an exact/LIKE-matched product row for relevance ordering.
     */
    private function scoreProductMatch(array $p, array $nq): int {
        $q = $nq['lower'];
        if ($q === '') {
            return 0;
        }

        $name = mb_strtolower((string)($p['name'] ?? ''));
        $sku  = mb_strtolower((string)($p['sku'] ?? ''));
        $code = 'mm' . str_pad((string)($p['id'] ?? 0), 3, '0', STR_PAD_LEFT);
        $cat  = mb_strtolower((string)($p['category'] ?? ''));
        $desc = mb_strtolower((string)($p['description'] ?? ''));
        $nameCompact = (string)preg_replace('/[^a-z0-9]/i', '', $name);

        $score = 0;

        if ($name === $q || $sku === $q || $code === $q || ($nq['skuNormalized'] !== '' && ($sku === $nq['skuNormalized'] || $code === $nq['skuNormalized']))) {
            $score += 1000;
        } elseif (str_starts_with($name, $q) || str_starts_with($sku, $q) || str_starts_with($code, $q)) {
            $score += 500;
        } elseif (str_contains($name, $q)) {
            $score += 320;
        } elseif ($nq['compact'] !== '' && str_contains($nameCompact, $nq['compact'])) {
            $score += 240;
        }

        if ($cat === $q) {
            $score += 260;
        } elseif (str_contains($cat, $q)) {
            $score += 140;
        }

        $nameTokenHits = 0;
        foreach ($nq['tokens'] as $tok) {
            if (str_contains($name, $tok)) {
                $nameTokenHits++;
                $score += 55;
                if (preg_match('/(^|[\s\-\/(])' . preg_quote($tok, '/') . '/u', $name)) {
                    $score += 20;
                }
            } elseif (str_contains($cat, $tok)) {
                $score += 30;
            } elseif (str_contains($sku, $tok) || str_contains($code, $tok)) {
                $score += 35;
            } elseif (str_contains($desc, $tok)) {
                $score += 12;
            }
        }

        if (!empty($nq['tokens']) && $nameTokenHits === count($nq['tokens'])) {
            $score += 90;
        }

        if ((int)($p['stock_quantity'] ?? 0) > 0) {
            $score += 15;
        }
        if (!empty($p['is_featured'])) {
            $score += 5;
        }

        return $score;
    }

    /**
     * Fuzzy fallback matching when exact/LIKE search finds zero rows (e.g., minor typos).
     *
     * @return array{items: array, suggestion: ?string}
     */
    private function fuzzyMatchProducts(array $candidates, array $nq): array {
        $q = $nq['lower'];
        if ($q === '' || mb_strlen($q) < 3) {
            return ['items' => [], 'suggestion' => null];
        }

        $scored = [];
        $bestSuggestion = null;
        $bestSugScore = 0.0;

        foreach ($candidates as $p) {
            $name = (string)($p['name'] ?? '');
            $cat  = (string)($p['category'] ?? '');
            $nameLower = mb_strtolower($name);
            $catLower  = mb_strtolower($cat);

            $nameCompact = (string)preg_replace('/[^a-z0-9]/i', '', $nameLower);
            if ($nq['compact'] !== '' && str_contains($nameCompact, $nq['compact'])) {
                $p['_fuzzy_score'] = 95.0;
                $scored[] = $p;
                continue;
            }

            $words = preg_split('/[\s\-\/,()]+/u', $nameLower . ' ' . $catLower, -1, PREG_SPLIT_NO_EMPTY);
            $tokenScores = [];
            $matchedTokens = 0;

            foreach ($nq['tokens'] as $tok) {
                $tokLen = strlen($tok);
                if ($tokLen < 2) {
                    continue;
                }
                $bestTokScore = 0.0;
                foreach ($words as $w) {
                    if ($w === $tok) {
                        $bestTokScore = 100.0;
                        break;
                    }
                    if (str_contains($w, $tok) || ($tokLen >= 4 && str_contains($tok, $w) && strlen($w) >= 4)) {
                        $bestTokScore = max($bestTokScore, 88.0);
                        continue;
                    }
                    if ($tokLen >= 4 && strlen($w) >= 3) {
                        $maxDist = $tokLen >= 6 ? 2 : 1;
                        $dist = levenshtein($tok, $w);
                        if ($dist <= $maxDist) {
                            $sim = 0.0;
                            similar_text($tok, $w, $sim);
                            $candScore = max(70.0, $sim);
                            if ($candScore > $bestTokScore) {
                                $bestTokScore = $candScore;
                            }
                            if ($candScore > $bestSugScore) {
                                $bestSugScore = $candScore;
                                $bestSuggestion = $w;
                            }
                        }
                    }
                }
                if ($bestTokScore >= 65.0) {
                    $matchedTokens++;
                }
                $tokenScores[] = $bestTokScore;
            }

            $simFull = 0.0;
            similar_text($q, $nameLower, $simFull);

            $tokenCount = count($tokenScores);
            $avgTokScore = $tokenCount > 0 ? (array_sum($tokenScores) / $tokenCount) : 0.0;

            $isMatch = false;
            if ($tokenCount > 0 && $matchedTokens === $tokenCount && $avgTokScore >= 68.0) {
                $isMatch = true;
            } elseif ($tokenCount > 1 && $matchedTokens >= ceil($tokenCount * 0.6) && $avgTokScore >= 65.0) {
                $isMatch = true;
            } elseif ($simFull >= 62.0) {
                $isMatch = true;
            }

            if ($isMatch) {
                $p['_fuzzy_score'] = max($avgTokScore, $simFull) + ((int)($p['stock_quantity'] ?? 0) > 0 ? 5.0 : 0.0);
                $scored[] = $p;
            }
        }

        usort($scored, static function (array $a, array $b): int {
            return ($b['_fuzzy_score'] <=> $a['_fuzzy_score']) ?: ((int)$a['id'] <=> (int)$b['id']);
        });

        foreach ($scored as &$item) {
            unset($item['_fuzzy_score']);
        }
        unset($item);

        if ($bestSuggestion === null && !empty($scored)) {
            $bestSuggestion = (string)$scored[0]['name'];
        }

        return ['items' => $scored, 'suggestion' => $bestSuggestion];
    }

    /**
     * Apply the requested catalogue sort mode.
     */
    private function sortProducts(array $products, string $sort, bool $hasQuery): array {
        if ($sort === 'relevance' && $hasQuery) {
            return $products; // Already sorted by relevance score
        }

        usort($products, static function (array $a, array $b) use ($sort, $hasQuery): int {
            $aIn = (int)($a['stock_quantity'] ?? 0) > 0 ? 1 : 0;
            $bIn = (int)($b['stock_quantity'] ?? 0) > 0 ? 1 : 0;

            return match ($sort) {
                'price_asc' => ((float)$a['price'] <=> (float)$b['price']) ?: ((int)$a['id'] <=> (int)$b['id']),
                'price_desc' => ((float)$b['price'] <=> (float)$a['price']) ?: ((int)$a['id'] <=> (int)$b['id']),
                'name_asc' => strcasecmp((string)$a['name'], (string)$b['name']) ?: ((int)$a['id'] <=> (int)$b['id']),
                'discount_desc' => (function () use ($a, $b): int {
                    $aOrig = (float)($a['original_price'] ?? 0);
                    $bOrig = (float)($b['original_price'] ?? 0);
                    $aPct = ($aOrig > (float)$a['price']) ? (($aOrig - (float)$a['price']) / $aOrig) : 0.0;
                    $bPct = ($bOrig > (float)$b['price']) ? (($bOrig - (float)$b['price']) / $bOrig) : 0.0;
                    return ($bPct <=> $aPct) ?: ((int)$a['id'] <=> (int)$b['id']);
                })(),
                default => $hasQuery
                    ? 0
                    : (((($b['is_featured'] ?? 0) <=> ($a['is_featured'] ?? 0))
                        ?: ($bIn <=> $aIn))
                        ?: ((int)$a['id'] <=> (int)$b['id'])),
            };
        });

        return $products;
    }

    /**
     * Core catalogue query & search pipeline shared by index() and searchSuggest().
     */
    private function queryCatalogue(PDO $pdo, array $opts): array {
        $nq = $this->normalizeSearchQuery((string)($opts['q'] ?? ''));
        $catFilter = trim((string)($opts['cat'] ?? 'all'));
        $inStockOnly = !empty($opts['in_stock']);
        $sort = strtolower(trim((string)($opts['sort'] ?? '')));
        if (!in_array($sort, ['relevance', 'featured', 'price_asc', 'price_desc', 'name_asc', 'discount_desc'], true)) {
            $sort = $nq['lower'] !== '' ? 'relevance' : 'featured';
        }

        $where = ['p.is_active = 1'];
        $params = [];

        if ($inStockOnly) {
            $where[] = 'p.stock_quantity > 0';
        }

        if ($nq['lower'] !== '') {
            $tokenClauses = [];
            $i = 0;
            foreach ($nq['tokens'] as $tok) {
                $like = '%' . $tok . '%';
                $kName = ":t{$i}_name";
                $kSku  = ":t{$i}_sku";
                $kCode = ":t{$i}_code";
                $kCat  = ":t{$i}_cat";
                $kDesc = ":t{$i}_desc";
                $kSlug = ":t{$i}_slug";

                $tokenClauses[] = "(p.name LIKE {$kName} OR p.sku LIKE {$kSku} OR CONCAT('MM', LPAD(p.id, 3, '0')) LIKE {$kCode} OR c.name LIKE {$kCat} OR p.description LIKE {$kDesc} OR p.slug LIKE {$kSlug})";
                $params[$kName] = $like;
                $params[$kSku]  = $like;
                $params[$kCode] = $like;
                $params[$kCat]  = $like;
                $params[$kDesc] = $like;
                $params[$kSlug] = $like;
                $i++;
            }

            $searchBranches = [];
            if (!empty($tokenClauses)) {
                $searchBranches[] = '(' . implode(' AND ', $tokenClauses) . ')';
            }

            if ($nq['compact'] !== '' && strlen($nq['compact']) >= 3) {
                $compactLike = '%' . $nq['compact'] . '%';
                $searchBranches[] = "REPLACE(REPLACE(LOWER(p.name), ' ', ''), '-', '') LIKE :q_compact_name";
                $searchBranches[] = "REPLACE(REPLACE(LOWER(COALESCE(p.sku, '')), ' ', ''), '-', '') LIKE :q_compact_sku";
                $params[':q_compact_name'] = $compactLike;
                $params[':q_compact_sku']  = $compactLike;
            }

            if ($nq['skuNormalized'] !== '') {
                $searchBranches[] = "LOWER(COALESCE(p.sku, '')) = :q_sku_exact OR CONCAT('mm', LPAD(p.id, 3, '0')) = :q_code_exact";
                $params[':q_sku_exact']  = $nq['skuNormalized'];
                $params[':q_code_exact'] = $nq['skuNormalized'];
            }

            if (!empty($searchBranches)) {
                $where[] = '(' . implode(' OR ', $searchBranches) . ')';
            }
        }

        $sql = "
            SELECT p.id, p.category_id, p.sku, p.name, p.slug, p.description,
                   p.price, p.original_price, p.stock_quantity, p.image,
                   p.requires_prescription, p.is_featured, p.is_active,
                   c.name AS category, c.slug AS category_slug
            FROM products p
            LEFT JOIN categories c ON p.category_id = c.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY p.id ASC
        ";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val, PDO::PARAM_STR);
        }
        $stmt->execute();
        $matched = $stmt->fetchAll() ?: [];

        $isFuzzy = false;
        $suggestion = null;

        if (empty($matched) && $nq['lower'] !== '') {
            $candSql = "
                SELECT p.id, p.category_id, p.sku, p.name, p.slug, p.description,
                       p.price, p.original_price, p.stock_quantity, p.image,
                       p.requires_prescription, p.is_featured, p.is_active,
                       c.name AS category, c.slug AS category_slug
                FROM products p
                LEFT JOIN categories c ON p.category_id = c.id
                WHERE p.is_active = 1" . ($inStockOnly ? " AND p.stock_quantity > 0" : "") . "
                ORDER BY p.id ASC
            ";
            $candidates = $pdo->query($candSql)->fetchAll() ?: [];
            $fuzzy = $this->fuzzyMatchProducts($candidates, $nq);
            if (!empty($fuzzy['items'])) {
                $matched = $fuzzy['items'];
                $isFuzzy = true;
                $suggestion = $fuzzy['suggestion'];
            }
        } elseif ($nq['lower'] !== '' && count($matched) > 1) {
            usort($matched, function (array $a, array $b) use ($nq): int {
                $sa = $this->scoreProductMatch($a, $nq);
                $sb = $this->scoreProductMatch($b, $nq);
                return ($sb <=> $sa) ?: ((int)$a['id'] <=> (int)$b['id']);
            });
        }

        // Compute per-shelf counts across matched items (before category filter) so shelf chips update dynamically
        $catCounts = [];
        foreach ($matched as $item) {
            $cName = $item['category'] ?: 'Pharmacy';
            $catCounts[$cName] = ($catCounts[$cName] ?? 0) + 1;
        }
        $unfilteredCount = count($matched);

        // Apply category filter if selected
        if ($catFilter !== '' && strcasecmp($catFilter, 'all') !== 0) {
            $matched = array_values(array_filter($matched, static function (array $item) use ($catFilter): bool {
                $cName = (string)($item['category'] ?? '');
                $cSlug = (string)($item['category_slug'] ?? '');
                $cId   = (string)($item['category_id'] ?? '');
                return strcasecmp($cName, $catFilter) === 0
                    || ($cSlug !== '' && strcasecmp($cSlug, $catFilter) === 0)
                    || (ctype_digit($catFilter) && $cId === $catFilter);
            }));
        }

        $matched = $this->sortProducts($matched, $sort, $nq['lower'] !== '');

        return [
            'query'           => $nq['raw'],
            'cat'             => $catFilter === '' ? 'all' : $catFilter,
            'sort'            => $sort,
            'inStockOnly'     => $inStockOnly,
            'products'        => $matched,
            'catCounts'       => $catCounts,
            'unfilteredCount' => $unfilteredCount,
            'isFuzzy'         => $isFuzzy,
            'suggestion'      => $suggestion,
        ];
    }

    public function index() {
        $pdo = Database::getConnection();
        $categories = [];
        $totalActive = 0;

        $result = [
            'query'           => trim((string)($_GET['q'] ?? '')),
            'cat'             => trim((string)($_GET['cat'] ?? 'all')),
            'sort'            => strtolower(trim((string)($_GET['sort'] ?? ''))),
            'inStockOnly'     => !empty($_GET['in_stock']) && $_GET['in_stock'] !== '0',
            'products'        => [],
            'catCounts'       => [],
            'unfilteredCount' => 0,
            'isFuzzy'         => false,
            'suggestion'      => null,
        ];

        if ($pdo) {
            try {
                $totalActive = (int)$pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1")->fetchColumn();
                $cStmt = $pdo->query("SELECT id, name, slug FROM categories WHERE is_active = 1 ORDER BY id ASC");
                $categories = $cStmt->fetchAll() ?: [];

                $result = $this->queryCatalogue($pdo, [
                    'q'        => $_GET['q'] ?? '',
                    'cat'      => $_GET['cat'] ?? 'all',
                    'sort'     => $_GET['sort'] ?? '',
                    'in_stock' => !empty($_GET['in_stock']) && $_GET['in_stock'] !== '0',
                ]);
            } catch (PDOException $e) {
                error_log("ProductController error: " . $e->getMessage());
            }
        }

        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || isset($_GET['ajax']);

        if ($isAjax) {
            ob_start();
            if (!empty($result['products'])) {
                foreach ($result['products'] as $i => $product) {
                    Controller::component('product_card', ['product' => $product, 'index' => $i]);
                }
            }
            $cardsHtml = ob_get_clean();

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success'         => true,
                'query'           => $result['query'],
                'cat'             => $result['cat'],
                'sort'            => $result['sort'],
                'inStockOnly'     => $result['inStockOnly'],
                'count'           => count($result['products']),
                'unfilteredCount' => $result['unfilteredCount'],
                'totalActive'     => $totalActive,
                'catCounts'       => $result['catCounts'],
                'isFuzzy'         => $result['isFuzzy'],
                'suggestion'      => $result['suggestion'],
                'productsHtml'    => $cardsHtml,
            ]);
            exit;
        }

        $pageTitle = $result['query'] !== ''
            ? ('Search: ' . htmlspecialchars($result['query']) . ' - MediMax.com')
            : 'Products - MediMax.com';

        $this->view('pages/products', [
            'products'        => $result['products'],
            'categories'      => $categories,
            'catCounts'       => $result['catCounts'],
            'unfilteredCount' => $result['unfilteredCount'],
            'totalActive'     => $totalActive,
            'searchQuery'     => $result['query'],
            'selectedCat'     => $result['cat'],
            'selectedSort'    => $result['sort'],
            'inStockOnly'     => $result['inStockOnly'],
            'isFuzzy'         => $result['isFuzzy'],
            'suggestion'      => $result['suggestion'],
            'pageTitle'       => $pageTitle,
        ]);
    }

    /**
     * Instant live-search suggestions endpoint for navbar autocomplete (?page=products/search&q=...)
     */
    public function searchSuggest() {
        $rawQuery = (string)($_GET['q'] ?? '');
        $limit = max(1, min(10, (int)($_GET['limit'] ?? 6)));
        $nq = $this->normalizeSearchQuery($rawQuery);

        $pdo = Database::getConnection();
        if (!$pdo || $nq['raw'] === '') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success'    => true,
                'query'      => $nq['raw'],
                'total'      => 0,
                'is_fuzzy'   => false,
                'suggestion' => null,
                'categories' => [],
                'items'      => [],
            ]);
            exit;
        }

        try {
            $result = $this->queryCatalogue($pdo, [
                'q'    => $nq['raw'],
                'sort' => 'relevance',
            ]);

            // Also find matching active categories
            $catStmt = $pdo->prepare("SELECT id, name, slug FROM categories WHERE is_active = 1 AND LOWER(name) LIKE :q ORDER BY id ASC LIMIT 3");
            $catStmt->execute([':q' => '%' . $nq['lower'] . '%']);
            $matchedCats = [];
            foreach ($catStmt->fetchAll() ?: [] as $cat) {
                $matchedCats[] = [
                    'name' => $cat['name'],
                    'url'  => url('products') . '&cat=' . urlencode($cat['name']),
                ];
            }

            $items = [];
            foreach (array_slice($result['products'], 0, $limit) as $p) {
                $pid = (int)$p['id'];
                $sku = !empty($p['sku']) ? $p['sku'] : ('MM' . str_pad((string)$pid, 3, '0', STR_PAD_LEFT));
                $items[] = [
                    'id'                    => $pid,
                    'name'                  => $p['name'],
                    'sku'                   => $sku,
                    'category'              => $p['category'] ?: 'Pharmacy',
                    'price'                 => (float)$p['price'],
                    'original_price'        => $p['original_price'] !== null ? (float)$p['original_price'] : null,
                    'stock_quantity'        => (int)$p['stock_quantity'],
                    'requires_prescription' => !empty($p['requires_prescription']),
                    'image_url'             => asset('images/' . ($p['image'] ?: 'placeholder.png')),
                    'url'                   => url('product') . '&id=' . $pid,
                ];
            }

            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'success'    => true,
                'query'      => $nq['raw'],
                'total'      => count($result['products']),
                'is_fuzzy'   => $result['isFuzzy'],
                'suggestion' => $result['suggestion'],
                'categories' => $matchedCats,
                'items'      => $items,
            ]);
            exit;
        } catch (PDOException $e) {
            error_log("ProductController searchSuggest error: " . $e->getMessage());
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'items' => [], 'total' => 0]);
            exit;
        }
    }

    public function detail() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $id = (int)($_GET['id'] ?? 0);
        $slug = trim($_GET['slug'] ?? '');

        $pdo = Database::getConnection();
        $product = null;
        $relatedProducts = [];
        $categories = [];

        if ($pdo) {
            try {
                if ($id > 0) {
                    $stmt = $pdo->prepare("
                        SELECT p.*, c.name AS category, c.slug AS category_slug 
                        FROM products p 
                        LEFT JOIN categories c ON p.category_id = c.id 
                        WHERE p.id = :id AND p.is_active = 1 
                        LIMIT 1
                    ");
                    $stmt->execute([':id' => $id]);
                    $product = $stmt->fetch();
                } elseif (!empty($slug)) {
                    $stmt = $pdo->prepare("
                        SELECT p.*, c.name AS category, c.slug AS category_slug 
                        FROM products p 
                        LEFT JOIN categories c ON p.category_id = c.id 
                        WHERE p.slug = :slug AND p.is_active = 1 
                        LIMIT 1
                    ");
                    $stmt->execute([':slug' => $slug]);
                    $product = $stmt->fetch();
                }

                if ($product) {
                    $productId = (int)$product['id'];
                    $catId = (int)($product['category_id'] ?? 0);

                    // Fetch up to 4 related products from same category or active products
                    $relStmt = $pdo->prepare("
                        SELECT p.*, c.name AS category 
                        FROM products p 
                        LEFT JOIN categories c ON p.category_id = c.id 
                        WHERE p.is_active = 1 AND p.id != :cur_id 
                        ORDER BY (p.category_id = :cat_id) DESC, p.id ASC 
                        LIMIT 4
                    ");
                    $relStmt->execute([
                        ':cur_id' => $productId,
                        ':cat_id' => $catId
                    ]);
                    $relatedProducts = $relStmt->fetchAll();

                    $cStmt = $pdo->query("SELECT id, name, slug FROM categories WHERE is_active = 1 ORDER BY id ASC");
                    $categories = $cStmt->fetchAll();
                }
            } catch (PDOException $e) {
                error_log("Product detail error: " . $e->getMessage());
            }
        }

        if (!$product) {
            $_SESSION['flash_error'] = 'The requested medicine or wellness product could not be found.';
            header('Location: ' . url('products'));
            exit;
        }

        $this->view('pages/product_detail', [
            'product'         => $product,
            'relatedProducts' => $relatedProducts,
            'categories'      => $categories,
            'pageTitle'       => htmlspecialchars($product['name']) . ' - MediMax.com'
        ]);
    }
}

