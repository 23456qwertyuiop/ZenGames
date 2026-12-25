<?php
declare(strict_types=1);

final class ZipService
{
    private const MAX_ZIP_BYTES = 33554432;      // 32 MB
    private const MAX_UNCOMPRESSED = 67108864;   // 64 MB
    private const MAX_ENTRIES = 120;
    private const ALLOWED_ASSET_EXTS = [
        'glb' => ['model_glb', 'model/gltf-binary'],
        'png' => ['image', 'image/png'],
        'jpg' => ['image', 'image/jpeg'],
        'jpeg' => ['image', 'image/jpeg'],
        'webp' => ['image', 'image/webp'],
        'wav' => ['audio', 'audio/wav'],
        'mp3' => ['audio', 'audio/mpeg'],
        'ogg' => ['audio', 'audio/ogg'],
    ];

    public static function exportGameZip(array $game): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('服务器未启用 PHP zip 扩展');
        }

        $tmpDir = zg_resolve_path('storage/tmp');
        zg_ensure_dir($tmpDir, 0700);
        $zipPath = $tmpDir . '/export_' . (int) $game['id'] . '_' . bin2hex(random_bytes(6)) . '.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('无法创建导出压缩包');
        }

        $pdo = db();
        $assetStmt = $pdo->prepare('SELECT * FROM game_assets WHERE game_id = ? ORDER BY id ASC');
        $assetStmt->execute([(int) $game['id']]);
        $assets = $assetStmt->fetchAll();

        $assetsIndex = [];
        $uploadRoot = zg_resolve_path(zg_cfg('UPLOAD_DIR', 'storage/uploads'));
        $usedNames = [];

        foreach ($assets as $asset) {
            $full = $uploadRoot . '/' . ltrim((string) $asset['storage_rel'], '/');
            if (!is_file($full)) {
                continue;
            }
            $base = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $asset['filename']) ?: ('asset_' . $asset['id']);
            while (isset($usedNames[$base])) {
                $base = $asset['id'] . '_' . $base;
            }
            $usedNames[$base] = true;
            $zip->addFile($full, 'assets/' . $base);
            $assetsIndex[] = [
                'old_id' => (int) $asset['id'],
                'filename' => $base,
                'asset_type' => (string) $asset['asset_type'],
                'mime_type' => (string) $asset['mime_type'],
                'is_cover' => ((int) ($game['cover_asset_id'] ?? 0) === (int) $asset['id']),
            ];
        }

        $kvStmt = $pdo->prepare("SELECT store_key, value_json FROM dev_kv_store WHERE game_id = ? AND scope = 'global' ORDER BY store_key ASC LIMIT 200");
        $kvStmt->execute([(int) $game['id']]);
        $kvRows = [];
        foreach ($kvStmt->fetchAll() as $row) {
            $kvRows[] = [
                'key' => (string) $row['store_key'],
                'value' => json_decode((string) $row['value_json'], true),
            ];
        }

        $colStmt = $pdo->prepare("SELECT collection_name, doc_id, data_json FROM dev_collections WHERE game_id = ? AND owner_scope = 'global' ORDER BY id ASC LIMIT 300");
        $colStmt->execute([(int) $game['id']]);
        $colRows = [];
        foreach ($colStmt->fetchAll() as $row) {
            $colRows[] = [
                'collection' => (string) $row['collection_name'],
                'doc_id' => (string) $row['doc_id'],
                'data' => json_decode((string) $row['data_json'], true),
            ];
        }

        $manifest = [
            'format' => 'zengames-package',
            'format_version' => 1,
            'exported_at' => gmdate('c'),
            'title' => (string) $game['title'],
            'summary' => (string) $game['summary'],
            'description' => (string) $game['description'],
            'engine_mode' => (string) $game['engine_mode'],
            'category' => (string) $game['category'],
            'camera_mode' => (string) $game['camera_mode'],
            'tags' => (string) $game['tags'],
            'cover_color' => (string) $game['cover_color'],
            'assets' => $assetsIndex,
        ];

        $zip->addFromString('manifest.json', (string) json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $sceneDecoded = json_decode((string) $game['scene_json'], true);
        $zip->addFromString('scene.json', (string) json_encode(is_array($sceneDecoded) ? $sceneDecoded : [], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('db_seed.json', (string) json_encode(['kv' => $kvRows, 'collections' => $colRows], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $zip->addFromString('README.txt', "ZenGames 游戏包\n名称: {$game['title']}\n引擎模式: {$game['engine_mode']}\n可在 ZenGames 开发者工坊中直接导入此 .zip 文件。\n");
        $zip->close();

        return $zipPath;
    }

    public static function importGameZip(string $zipPath, array $user, ?int $targetGameId = null): array
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('服务器未启用 PHP zip 扩展');
        }
        if (!is_file($zipPath) || filesize($zipPath) > self::MAX_ZIP_BYTES) {
            throw new RuntimeException('ZIP 文件无效或超过 32MB 限制');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('无法打开 ZIP 文件，请确认格式正确');
        }

        try {
            if ($zip->numFiles <= 0 || $zip->numFiles > self::MAX_ENTRIES) {
                throw new RuntimeException('ZIP 内文件数量超出允许范围（最多 120 个）');
            }

            $totalUncompressed = 0;
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if (!is_array($stat)) {
                    continue;
                }
                $name = str_replace('\\', '/', (string) $stat['name']);
                if ($name === '' || str_starts_with($name, '/') || str_contains($name, '../') || $name === '..' || str_starts_with($name, '__MACOSX/')) {
                    continue;
                }
                $totalUncompressed += (int) ($stat['size'] ?? 0);
                if ($totalUncompressed > self::MAX_UNCOMPRESSED) {
                    throw new RuntimeException('ZIP 解压后总大小超过 64MB 限制');
                }
                $entries[$name] = $i;
            }

            // 支持根目录下嵌套一层文件夹（如 mygame/manifest.json）
            $prefix = '';
            if (!isset($entries['manifest.json']) && !isset($entries['scene.json'])) {
                foreach (array_keys($entries) as $k) {
                    if (str_ends_with($k, '/manifest.json')) {
                        $prefix = substr($k, 0, -strlen('manifest.json'));
                        break;
                    }
                    if (str_ends_with($k, '/scene.json') && $prefix === '') {
                        $prefix = substr($k, 0, -strlen('scene.json'));
                    }
                }
            }

            $manifestRaw = isset($entries[$prefix . 'manifest.json']) ? $zip->getFromIndex($entries[$prefix . 'manifest.json']) : false;
            $sceneRaw = isset($entries[$prefix . 'scene.json']) ? $zip->getFromIndex($entries[$prefix . 'scene.json']) : false;
            if (!is_string($sceneRaw)) {
                throw new RuntimeException('压缩包缺少 scene.json，无法识别为 ZenGames 游戏包');
            }

            $scene = json_decode($sceneRaw, true);
            if (!is_array($scene)) {
                throw new RuntimeException('scene.json JSON 格式错误');
            }
            $manifest = is_string($manifestRaw) ? (json_decode($manifestRaw, true) ?: []) : [];

            $engineMode = ($manifest['engine_mode'] ?? $scene['mode'] ?? '3d') === '2d' ? '2d' : '3d';
            $scene['mode'] = $engineMode;
            $title = trim((string) ($manifest['title'] ?? '导入的游戏'));
            if ($title === '') {
                $title = '导入的游戏';
            }
            $title = mb_substr($title, 0, 60);
            $summary = mb_substr(trim((string) ($manifest['summary'] ?? '')), 0, 200);
            $description = mb_substr(trim((string) ($manifest['description'] ?? '')), 0, 2000);
            $category = (string) ($manifest['category'] ?? 'adventure');
            if (!array_key_exists($category, ZG_CATEGORIES)) {
                $category = 'adventure';
            }
            $cameraMode = (string) ($manifest['camera_mode'] ?? ($scene['camera']['mode'] ?? ($engineMode === '2d' ? 'side_2d' : 'third_person')));
            if (!array_key_exists($cameraMode, ZG_CAMERA_MODES)) {
                $cameraMode = $engineMode === '2d' ? 'side_2d' : 'third_person';
            }
            $tags = mb_substr(trim((string) ($manifest['tags'] ?? '')), 0, 120);
            $coverColor = (string) ($manifest['cover_color'] ?? '#1873d3');
            if (preg_match('/^#[0-9a-fA-F]{6}$/', $coverColor) !== 1) {
                $coverColor = '#1873d3';
            }

            $pdo = db();
            $now = utc_now();

            if ($targetGameId !== null) {
                $existing = GameService::findById($targetGameId);
                if ($existing === null || (!is_admin($user) && (int) $existing['author_id'] !== (int) $user['id'])) {
                    throw new RuntimeException('无权导入到该游戏项目');
                }
                $gameId = (int) $existing['id'];
                $slug = (string) $existing['slug'];
                $upd = $pdo->prepare(
                    'UPDATE games SET title = ?, summary = ?, description = ?, engine_mode = ?, category = ?, camera_mode = ?, tags = ?, cover_color = ?, scene_json = ?, updated_at = ? WHERE id = ?'
                );
                $upd->execute([
                    $title,
                    $summary,
                    $description,
                    $engineMode,
                    $category,
                    $cameraMode,
                    $tags,
                    $coverColor,
                    json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $now,
                    $gameId,
                ]);
            } else {
                $slug = generate_slug();
                $ins = $pdo->prepare(
                    'INSERT INTO games (slug, author_id, title, summary, description, engine_mode, category, camera_mode, tags, cover_color, scene_json, status, api_key, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $slug,
                    (int) $user['id'],
                    $title,
                    $summary,
                    $description,
                    $engineMode,
                    $category,
                    $cameraMode,
                    $tags,
                    $coverColor,
                    json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'draft',
                    generate_api_key(),
                    $now,
                    $now,
                ]);
                $gameId = (int) $pdo->lastInsertId();
            }

            // 导入 assets/ 目录内受允许的素材并重映射 URL
            $manifestAssetsByName = [];
            if (!empty($manifest['assets']) && is_array($manifest['assets'])) {
                foreach ($manifest['assets'] as $ma) {
                    if (is_array($ma) && !empty($ma['filename'])) {
                        $manifestAssetsByName[(string) $ma['filename']] = $ma;
                    }
                }
            }

            $urlMap = [];
            $newCoverAssetId = null;
            $uploadRoot = zg_resolve_path(zg_cfg('UPLOAD_DIR', 'storage/uploads'));
            $gameUploadDir = $uploadRoot . '/games/' . $gameId;
            zg_ensure_dir($gameUploadDir, 0700);

            foreach ($entries as $entryName => $idx) {
                if (!str_starts_with($entryName, $prefix . 'assets/') || str_ends_with($entryName, '/')) {
                    continue;
                }
                $relFile = substr($entryName, strlen($prefix . 'assets/'));
                if (str_contains($relFile, '/')) {
                    continue;
                }
                $ext = strtolower(pathinfo($relFile, PATHINFO_EXTENSION));
                if (!isset(self::ALLOWED_ASSET_EXTS[$ext])) {
                    continue;
                }
                $blob = $zip->getFromIndex($idx);
                if (!is_string($blob) || strlen($blob) > 16777216) {
                    continue;
                }
                [$assetType, $mime] = self::ALLOWED_ASSET_EXTS[$ext];
                $meta = $manifestAssetsByName[$relFile] ?? [];
                if (!empty($meta['is_cover'])) {
                    $assetType = 'cover';
                }
                $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $relFile) ?: ('asset.' . $ext);
                $diskName = bin2hex(random_bytes(8)) . '.' . $ext;
                $storageRel = 'games/' . $gameId . '/' . $diskName;
                file_put_contents($uploadRoot . '/' . $storageRel, $blob);
                @chmod($uploadRoot . '/' . $storageRel, 0600);

                $insA = $pdo->prepare(
                    'INSERT INTO game_assets (game_id, filename, asset_type, mime_type, storage_rel, size_bytes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $insA->execute([$gameId, $safeName, $assetType, $mime, $storageRel, strlen($blob), $now]);
                $newAssetId = (int) $pdo->lastInsertId();
                if (!empty($meta['is_cover'])) {
                    $newCoverAssetId = $newAssetId;
                }
                if (!empty($meta['old_id'])) {
                    $urlMap[(int) $meta['old_id']] = '/media/games/' . $gameId . '/' . $newAssetId . '/' . rawurlencode($safeName);
                }
            }

            // 重映射 scene.json 中旧的 /media/games/{oldGame}/{oldAsset}/...
            if ($urlMap !== []) {
                $sceneText = json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if (is_string($sceneText)) {
                    $sceneText = preg_replace_callback(
                        '#/media/games/\d+/(\d+)/[^"\'\\\\\s]+#',
                        static fn(array $m): string => $urlMap[(int) $m[1]] ?? $m[0],
                        $sceneText
                    );
                    $pdo->prepare('UPDATE games SET scene_json = ? WHERE id = ?')->execute([$sceneText, $gameId]);
                }
            }

            if ($newCoverAssetId !== null) {
                $pdo->prepare('UPDATE games SET cover_asset_id = ? WHERE id = ?')->execute([$newCoverAssetId, $gameId]);
            }

            // 导入 db_seed.json 初始开发者数据
            if (isset($entries[$prefix . 'db_seed.json'])) {
                $seedRaw = $zip->getFromIndex($entries[$prefix . 'db_seed.json']);
                $seed = is_string($seedRaw) ? json_decode($seedRaw, true) : null;
                if (is_array($seed)) {
                    if (!empty($seed['kv']) && is_array($seed['kv'])) {
                        $stKv = $pdo->prepare(
                            'INSERT INTO dev_kv_store (game_id, scope, store_key, value_json, updated_at) VALUES (?, ?, ?, ?, ?)
                             ON CONFLICT(game_id, scope, store_key) DO UPDATE SET value_json = excluded.value_json, updated_at = excluded.updated_at'
                        );
                        foreach (array_slice($seed['kv'], 0, 100) as $row) {
                            if (is_array($row) && !empty($row['key']) && is_string($row['key'])) {
                                $stKv->execute([
                                    $gameId,
                                    'global',
                                    mb_substr($row['key'], 0, 80),
                                    json_encode($row['value'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                                    $now,
                                ]);
                            }
                        }
                    }
                    if (!empty($seed['collections']) && is_array($seed['collections'])) {
                        $stCol = $pdo->prepare(
                            'INSERT INTO dev_collections (game_id, collection_name, doc_id, owner_scope, data_json, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                             ON CONFLICT(game_id, collection_name, doc_id) DO UPDATE SET data_json = excluded.data_json, updated_at = excluded.updated_at'
                        );
                        foreach (array_slice($seed['collections'], 0, 150) as $row) {
                            if (is_array($row) && !empty($row['collection']) && !empty($row['doc_id'])) {
                                $stCol->execute([
                                    $gameId,
                                    preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $row['collection']) ?: 'items',
                                    preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $row['doc_id']) ?: bin2hex(random_bytes(6)),
                                    'global',
                                    json_encode($row['data'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                                    $now,
                                    $now,
                                ]);
                            }
                        }
                    }
                }
            }

            zg_audit((int) $user['id'], 'game_zip_import', 'game', (string) $gameId, 'title=' . $title);
            return GameService::findById($gameId) ?? ['id' => $gameId, 'slug' => $slug, 'title' => $title];
        } finally {
            $zip->close();
        }
    }
}
