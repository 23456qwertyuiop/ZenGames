<?php
declare(strict_types=1);

final class ZenGamesTemplates
{
    public static function listTemplates(): array
    {
        return [
            '3d_obby' => [
                'id' => '3d_obby',
                'name' => '3D 天空跑酷模板',
                'engine_mode' => '3d',
                'category' => 'parkour',
                'camera_mode' => 'third_person',
                'cover_color' => '#1873d3',
                'summary' => '第三人称 3D 浮空跑酷，含检查点、弹跳板、移动平台、金币与排行榜。',
            ],
            '3d_plaza' => [
                'id' => '3d_plaza',
                'name' => '3D 开放广场模板',
                'engine_mode' => '3d',
                'category' => 'adventure',
                'camera_mode' => 'third_person',
                'cover_color' => '#0f7661',
                'summary' => '类似 Roblox 大厅的 3D 探索世界，含建筑、树木、NPC 对话与云存档。',
            ],
            '2d_platformer' => [
                'id' => '2d_platformer',
                'name' => '2D 横版跳跃模板',
                'engine_mode' => '2d',
                'category' => 'arcade',
                'camera_mode' => 'side_2d',
                'cover_color' => '#b84a27',
                'summary' => '横版卷轴 2D 平台闯关，含弹簧、熔岩陷阱、移动台、检查点与终点旗。',
            ],
            '2d_topdown' => [
                'id' => '2d_topdown',
                'name' => '2D 俯视地牢模板',
                'engine_mode' => '2d',
                'category' => 'puzzle',
                'camera_mode' => 'top_down',
                'cover_color' => '#6750a4',
                'summary' => '俯视角 2D 迷宫探险，含墙体碰撞、宝箱收集、加速阵与计时排行。',
            ],
            '3d_blank' => [
                'id' => '3d_blank',
                'name' => '空白 3D 世界',
                'engine_mode' => '3d',
                'category' => 'sandbox',
                'camera_mode' => 'third_person',
                'cover_color' => '#3f5065',
                'summary' => '干净的 3D 地板、出生点与统一第三人称角色，自由搭建。',
            ],
            '2d_blank' => [
                'id' => '2d_blank',
                'name' => '空白 2D 舞台',
                'engine_mode' => '2d',
                'category' => 'sandbox',
                'camera_mode' => 'side_2d',
                'cover_color' => '#2d6a3e',
                'summary' => '干净的 2D 地面与出生点，适合快速制作 2D 游戏。',
            ],
        ];
    }

    public static function buildScene(string $templateId): array
    {
        return match ($templateId) {
            '3d_obby' => self::scene3dObby(),
            '3d_plaza' => self::scene3dPlaza(),
            '2d_platformer' => self::scene2dPlatformer(),
            '2d_topdown' => self::scene2dTopdown(),
            '2d_blank' => self::scene2dBlank(),
            default => self::scene3dBlank(),
        };
    }

    public static function officialShowcaseGames(): array
    {
        return [
            [
                'slug' => 'official-sky-obby',
                'title' => '天空跃迁 Obby',
                'summary' => '3D 浮空跑酷挑战：穿越弹跳平台、移动浮桥与激光熔岩，登上云端终点塔。',
                'description' => 'ZenGames 官方 3D 跑酷示范作品。使用 WASD / 方向键移动、空格跳跃、鼠标右键拖动旋转第三人称视角（移动端支持虚拟摇杆）。每收集一枚星币 +100 分，到达终点自动写入开发者云端排行榜。',
                'engine_mode' => '3d',
                'category' => 'parkour',
                'camera_mode' => 'third_person',
                'tags' => '3D,跑酷,Obby,第三人称,官方示范',
                'cover_color' => '#1873d3',
                'is_featured' => 1,
                'seed_plays' => 128,
                'seed_likes' => 36,
                'scene' => self::scene3dObby(),
                'seed_db' => [
                    'kv' => [
                        ['scope' => 'global', 'key' => 'motd', 'value' => '欢迎挑战天空跃迁！到达云端传送门即可上榜。'],
                        ['scope' => 'global', 'key' => 'best_tip', 'value' => '踩上绿色弹跳板可飞跃高台'],
                    ],
                    'leaderboard' => [
                        ['board' => 'main', 'player_key' => 'seed_1', 'player_name' => '云端行者', 'score' => 950],
                        ['board' => 'main', 'player_key' => 'seed_2', 'player_name' => '星海工匠', 'score' => 820],
                        ['board' => 'main', 'player_key' => 'seed_3', 'player_name' => '蓝天试玩员', 'score' => 700],
                    ],
                ],
            ],
            [
                'slug' => 'official-zen-plaza',
                'title' => '星港探索广场',
                'summary' => '3D 自由探索世界：漫步海港广场、与向导 NPC 对话、攀登灯塔收集能量晶体。',
                'description' => '展示 ZenGames 统一角色系统（ZenAvatar）、第三人称/第一人称自由切换、NPC 交互与开发者数据库云存档。收集广场各处的能量晶体，进度会自动保存到云端数据库。',
                'engine_mode' => '3d',
                'category' => 'adventure',
                'camera_mode' => 'third_person',
                'tags' => '3D,探索,广场,云存档,官方示范',
                'cover_color' => '#0f7661',
                'is_featured' => 1,
                'seed_plays' => 96,
                'seed_likes' => 29,
                'scene' => self::scene3dPlaza(),
                'seed_db' => [
                    'kv' => [
                        ['scope' => 'global', 'key' => 'plaza_welcome', 'value' => '星港广场已开放，找到全部 6 颗能量晶体！'],
                    ],
                    'leaderboard' => [
                        ['board' => 'main', 'player_key' => 'seed_p1', 'player_name' => '灯塔守望者', 'score' => 600],
                        ['board' => 'main', 'player_key' => 'seed_p2', 'player_name' => '海风漫步者', 'score' => 450],
                    ],
                ],
            ],
            [
                'slug' => 'official-pixel-canyon',
                'title' => '像素峡谷大冒险',
                'summary' => '2D 横版跳跃闯关：越过熔岩沟壑、借助弹簧冲刺，收集金币直达峡谷终点旗。',
                'description' => 'ZenGames 2D 物理引擎示范作品。采用统一的 2D ZenAvatar 角色外观，支持键盘 A/D + 空格及移动端触控虚拟按键，关卡结构完全由编辑器可视化搭建。',
                'engine_mode' => '2d',
                'category' => 'arcade',
                'camera_mode' => 'side_2d',
                'tags' => '2D,横版,平台跳跃,复古,官方示范',
                'cover_color' => '#b84a27',
                'is_featured' => 1,
                'seed_plays' => 84,
                'seed_likes' => 24,
                'scene' => self::scene2dPlatformer(),
                'seed_db' => [
                    'kv' => [
                        ['scope' => 'global', 'key' => 'stage_name', 'value' => '第 1 关：红岩峡谷'],
                    ],
                    'leaderboard' => [
                        ['board' => 'main', 'player_key' => 'seed_c1', 'player_name' => '峡谷飞侠', 'score' => 750],
                        ['board' => 'main', 'player_key' => 'seed_c2', 'player_name' => '像素先锋', 'score' => 550],
                    ],
                ],
            ],
            [
                'slug' => 'official-dungeon-quest',
                'title' => '秘境地牢寻宝',
                'summary' => '2D 俯视角迷宫解谜：避开红色机关陷阱，寻找隐藏的秘境宝石并安全撤离。',
                'description' => '展示 ZenGames 2D 俯视角移动控制、墙壁碰撞检测、陷阱重生与云端计分板，适合在此基础上二次创作成 RPG 或解谜游戏。',
                'engine_mode' => '2d',
                'category' => 'puzzle',
                'camera_mode' => 'top_down',
                'tags' => '2D,俯视角,地牢,解谜,官方示范',
                'cover_color' => '#6750a4',
                'is_featured' => 0,
                'seed_plays' => 62,
                'seed_likes' => 19,
                'scene' => self::scene2dTopdown(),
                'seed_db' => [
                    'leaderboard' => [
                        ['board' => 'main', 'player_key' => 'seed_d1', 'player_name' => '秘境学者', 'score' => 680],
                    ],
                ],
            ],
        ];
    }

    private static function scene3dObby(): array
    {
        return [
            'version' => 1,
            'mode' => '3d',
            'world' => [
                'skyColor' => '#cfe6ff',
                'fogColor' => '#cfe6ff',
                'fogDensity' => 0.008,
                'ambientColor' => '#dcebff',
                'ambientIntensity' => 0.78,
                'sunColor' => '#fff7e6',
                'sunIntensity' => 1.15,
                'gravity' => -24,
                'fallResetY' => -14,
            ],
            'camera' => [
                'mode' => 'third_person',
                'allowSwitch' => true,
                'distance' => 9.5,
                'height' => 4.2,
                'fov' => 60,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 8.2,
                'jumpForce' => 11.2,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                ['id' => 'spawn_1', 'name' => '起点平台', 'type' => 'spawn', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [6, 1, 6], 'color' => '#e3eefb', 'collider' => true],
                ['id' => 'p_1', 'name' => '青蓝跳台 1', 'type' => 'box', 'position' => [0, 0.5, -7], 'rotation' => [0, 0, 0], 'scale' => [3.5, 0.8, 3.5], 'color' => '#3b8ee6', 'collider' => true],
                ['id' => 'coin_1', 'name' => '星币 1', 'type' => 'coin', 'position' => [0, 2.0, -7], 'rotation' => [0, 0, 0], 'scale' => [0.9, 0.9, 0.9], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'p_2', 'name' => '青蓝跳台 2', 'type' => 'box', 'position' => [3.5, 1.3, -12.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 0.8, 3.2], 'color' => '#2877cf', 'collider' => true],
                ['id' => 'p_3', 'name' => '移动浮桥', 'type' => 'moving', 'position' => [0, 2.0, -18.5], 'rotation' => [0, 0, 0], 'scale' => [3.4, 0.7, 3.4], 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 4.5, 'speed' => 1.4]],
                ['id' => 'coin_2', 'name' => '星币 2', 'type' => 'coin', 'position' => [0, 3.6, -18.5], 'rotation' => [0, 0, 0], 'scale' => [0.9, 0.9, 0.9], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'cp_1', 'name' => '云端检查点', 'type' => 'checkpoint', 'position' => [0, 2.2, -25.5], 'rotation' => [0, 0, 0], 'scale' => [5.5, 1, 5.5], 'color' => '#0f7661', 'collider' => true],
                ['id' => 'haz_1', 'name' => '激光熔岩桥', 'type' => 'box', 'position' => [0, 2.2, -33.5], 'rotation' => [0, 0, 0], 'scale' => [5, 0.8, 8], 'color' => '#2b394a', 'collider' => true],
                ['id' => 'lava_1', 'name' => '红光陷阱 A', 'type' => 'hazard', 'position' => [0, 2.85, -31.5], 'rotation' => [0, 0, 0], 'scale' => [4.8, 0.5, 1.2], 'color' => '#d93829', 'collider' => false],
                ['id' => 'lava_2', 'name' => '红光陷阱 B', 'type' => 'hazard', 'position' => [0, 2.85, -35.5], 'rotation' => [0, 0, 0], 'scale' => [4.8, 0.5, 1.2], 'color' => '#d93829', 'collider' => false],
                ['id' => 'coin_3', 'name' => '星币 3', 'type' => 'coin', 'position' => [0, 4.1, -33.5], 'rotation' => [0, 0, 0], 'scale' => [0.9, 0.9, 0.9], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'bounce_1', 'name' => '超能弹跳板', 'type' => 'bounce', 'position' => [0, 2.6, -40.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 0.6, 3.2], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 19.5]],
                ['id' => 'p_high', 'name' => '云顶主台', 'type' => 'box', 'position' => [0, 8.2, -48.5], 'rotation' => [0, 0, 0], 'scale' => [7.5, 1, 7.5], 'color' => '#ffffff', 'collider' => true],
                ['id' => 'pillar_l', 'name' => '纪念柱左', 'type' => 'cylinder', 'position' => [-2.8, 10.7, -51], 'rotation' => [0, 0, 0], 'scale' => [0.7, 4, 0.7], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'pillar_r', 'name' => '纪念柱右', 'type' => 'cylinder', 'position' => [2.8, 10.7, -51], 'rotation' => [0, 0, 0], 'scale' => [0.7, 4, 0.7], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'coin_4', 'name' => '终极星币', 'type' => 'coin', 'position' => [0, 10.0, -47], 'rotation' => [0, 0, 0], 'scale' => [1.1, 1.1, 1.1], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 250]],
                ['id' => 'goal_1', 'name' => '云端终点门', 'type' => 'goal', 'position' => [0, 10.2, -51], 'rotation' => [0, 0, 0], 'scale' => [2.6, 3.2, 1.0], 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 300]],
            ],
            'triggers' => [
                ['id' => 'tr_1', 'event' => 'onStart', 'target' => '*', 'action' => 'toast', 'value' => '到达云端终点门，冲击最高分！'],
                ['id' => 'tr_2', 'event' => 'onGoal', 'target' => 'goal_1', 'action' => 'submitLeaderboard', 'value' => 'main'],
            ],
            'script' => "// ZenScript 示例（安全沙盒执行，无 eval）\non(\"start\") {\n  ui.toast(\"天空跃迁开始！WASD 移动，空格跳跃\");\n}\non(\"collect\") {\n  audio.play(\"coin\");\n}\non(\"goal\") {\n  leaderboard.submit(\"main\");\n  db.set(\"player\", \"obby_cleared\", \"true\");\n  ui.dialog(\"通关成功！你的成绩已上传至云端排行榜。\");\n}\n",
        ];
    }

    private static function scene3dPlaza(): array
    {
        return [
            'version' => 1,
            'mode' => '3d',
            'world' => [
                'skyColor' => '#dceeff',
                'fogColor' => '#dceeff',
                'fogDensity' => 0.005,
                'ambientColor' => '#e8f3ff',
                'ambientIntensity' => 0.85,
                'sunColor' => '#fff9eb',
                'sunIntensity' => 1.1,
                'gravity' => -22,
                'fallResetY' => -12,
            ],
            'camera' => [
                'mode' => 'third_person',
                'allowSwitch' => true,
                'distance' => 10,
                'height' => 4.5,
                'fov' => 60,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 8.5,
                'jumpForce' => 10.5,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                ['id' => 'ground', 'name' => '星港主广场', 'type' => 'box', 'position' => [0, -0.5, 0], 'rotation' => [0, 0, 0], 'scale' => [44, 1, 44], 'color' => '#d5e6f7', 'collider' => true],
                ['id' => 'spawn_plaza', 'name' => '广场出生台', 'type' => 'spawn', 'position' => [0, 0.1, 10], 'rotation' => [0, 0, 0], 'scale' => [4.5, 0.4, 4.5], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'fountain_base', 'name' => '中心水池台', 'type' => 'cylinder', 'position' => [0, 0.5, 0], 'rotation' => [0, 0, 0], 'scale' => [5.5, 1, 5.5], 'color' => '#86c5f4', 'collider' => true],
                ['id' => 'fountain_core', 'name' => '水池雕柱', 'type' => 'cylinder', 'position' => [0, 2.2, 0], 'rotation' => [0, 0, 0], 'scale' => [1.4, 3.2, 1.4], 'color' => '#ffffff', 'collider' => true],
                ['id' => 'npc_guide', 'name' => '星港向导', 'type' => 'npc', 'position' => [3.5, 1.0, 7], 'rotation' => [0, -0.4, 0], 'scale' => [1.1, 2.0, 1.1], 'color' => '#0f7661', 'collider' => true, 'props' => ['dialog' => '欢迎来到星港广场！四周和灯塔顶部分布着能量晶体，快去收集吧！按 V 可切换第一/第三人称视角。']],
                ['id' => 'house_1', 'name' => '创作者工坊建筑', 'type' => 'box', 'position' => [-12, 3, -4], 'rotation' => [0, 0, 0], 'scale' => [8, 6, 8], 'color' => '#f5efe6', 'collider' => true],
                ['id' => 'house_1_roof', 'name' => '工坊屋顶', 'type' => 'box', 'position' => [-12, 6.4, -4], 'rotation' => [0, 0, 0], 'scale' => [9, 0.8, 9], 'color' => '#b84a27', 'collider' => true],
                ['id' => 'tower_1', 'name' => '观海灯塔底座', 'type' => 'box', 'position' => [12, 2, -10], 'rotation' => [0, 0, 0], 'scale' => [6, 4, 6], 'color' => '#ffffff', 'collider' => true],
                ['id' => 'step_1', 'name' => '灯塔阶梯 1', 'type' => 'box', 'position' => [7.5, 1.4, -10], 'rotation' => [0, 0, 0], 'scale' => [3, 0.6, 3], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'step_2', 'name' => '灯塔阶梯 2', 'type' => 'box', 'position' => [7.5, 3.0, -6.5], 'rotation' => [0, 0, 0], 'scale' => [3, 0.6, 3], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'tower_2', 'name' => '灯塔二层台', 'type' => 'box', 'position' => [12, 5.2, -10], 'rotation' => [0, 0, 0], 'scale' => [4.5, 2.5, 4.5], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'bounce_tower', 'name' => '观景弹跳垫', 'type' => 'bounce', 'position' => [12, 4.2, -5], 'rotation' => [0, 0, 0], 'scale' => [2.6, 0.5, 2.6], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 16]],
                ['id' => 'tree_1', 'name' => '广场绿树 1', 'type' => 'tree', 'position' => [-9, 0, 9], 'rotation' => [0, 0, 0], 'scale' => [1.2, 1.2, 1.2], 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'tree_2', 'name' => '广场绿树 2', 'type' => 'tree', 'position' => [11, 0, 10], 'rotation' => [0, 0, 0], 'scale' => [1.3, 1.3, 1.3], 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'tree_3', 'name' => '广场绿树 3', 'type' => 'tree', 'position' => [-12, 0, -14], 'rotation' => [0, 0, 0], 'scale' => [1.4, 1.4, 1.4], 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'c1', 'name' => '能量晶体 1', 'type' => 'coin', 'position' => [0, 4.6, 0], 'rotation' => [0, 0, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'c2', 'name' => '能量晶体 2', 'type' => 'coin', 'position' => [-12, 7.8, -4], 'rotation' => [0, 0, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'c3', 'name' => '能量晶体 3', 'type' => 'coin', 'position' => [12, 7.6, -10], 'rotation' => [0, 0, 0], 'scale' => [1.1, 1.1, 1.1], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 200]],
                ['id' => 'c4', 'name' => '能量晶体 4', 'type' => 'coin', 'position' => [-9, 1.6, 13], 'rotation' => [0, 0, 0], 'scale' => [0.9, 0.9, 0.9], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'c5', 'name' => '能量晶体 5', 'type' => 'coin', 'position' => [14, 1.6, 6], 'rotation' => [0, 0, 0], 'scale' => [0.9, 0.9, 0.9], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 100]],
            ],
            'triggers' => [
                ['id' => 'tr_p1', 'event' => 'onStart', 'target' => '*', 'action' => 'toast', 'value' => '欢迎来到星港广场！探索并收集能量晶体吧'],
            ],
            'script' => "on(\"start\") {\n  ui.toast(\"欢迎来到星港探索广场！按 V 可切换视角\");\n}\non(\"collect\") {\n  audio.play(\"coin\");\n  leaderboard.submit(\"main\");\n}\n",
        ];
    }

    private static function scene2dPlatformer(): array
    {
        return [
            'version' => 1,
            'mode' => '2d',
            'world' => [
                'skyColor' => '#e8f3ff',
                'groundColor' => '#2d6a3e',
                'gravity' => 1350,
                'width' => 2400,
                'height' => 720,
            ],
            'camera' => [
                'mode' => 'side_2d',
                'allowSwitch' => false,
                'zoom' => 1.0,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 310,
                'jumpForce' => 580,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                ['id' => 'sp2d', 'name' => '出生点', 'type' => 'spawn', 'x' => 80, 'y' => 500, 'w' => 48, 'h' => 48, 'color' => '#1873d3', 'collider' => false],
                ['id' => 'g1', 'name' => '起始草地', 'type' => 'platform', 'x' => 0, 'y' => 560, 'w' => 420, 'h' => 140, 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'c2d_1', 'name' => '金币 1', 'type' => 'coin', 'x' => 260, 'y' => 500, 'w' => 30, 'h' => 30, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'lava2d_1', 'name' => '峡谷熔岩', 'type' => 'hazard', 'x' => 420, 'y' => 620, 'w' => 260, 'h' => 80, 'color' => '#d93829', 'collider' => false],
                ['id' => 'p2d_1', 'name' => '悬空石板', 'type' => 'platform', 'x' => 490, 'y' => 480, 'w' => 140, 'h' => 28, 'color' => '#8f5c00', 'collider' => true],
                ['id' => 'c2d_2', 'name' => '金币 2', 'type' => 'coin', 'x' => 545, 'y' => 430, 'w' => 30, 'h' => 30, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'g2', 'name' => '中段岩台', 'type' => 'platform', 'x' => 680, 'y' => 560, 'w' => 360, 'h' => 140, 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'cp2d_1', 'name' => '检查点', 'type' => 'checkpoint', 'x' => 760, 'y' => 496, 'w' => 40, 'h' => 64, 'color' => '#0f7661', 'collider' => false],
                ['id' => 'spring_1', 'name' => '弹簧板', 'type' => 'bounce', 'x' => 940, 'y' => 536, 'w' => 56, 'h' => 24, 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 860]],
                ['id' => 'p2d_2', 'name' => '高空平台', 'type' => 'platform', 'x' => 1080, 'y' => 330, 'w' => 200, 'h' => 28, 'color' => '#1873d3', 'collider' => true],
                ['id' => 'c2d_3', 'name' => '高空金币', 'type' => 'coin', 'x' => 1165, 'y' => 280, 'w' => 30, 'h' => 30, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'mov2d_1', 'name' => '移动吊板', 'type' => 'moving', 'x' => 1380, 'y' => 380, 'w' => 140, 'h' => 26, 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 130, 'speed' => 1.8]],
                ['id' => 'g3', 'name' => '终点高台', 'type' => 'platform', 'x' => 1640, 'y' => 460, 'w' => 480, 'h' => 240, 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'c2d_4', 'name' => '终极金币', 'type' => 'coin', 'x' => 1760, 'y' => 400, 'w' => 32, 'h' => 32, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 200]],
                ['id' => 'goal2d', 'name' => '峡谷终点旗', 'type' => 'goal', 'x' => 1940, 'y' => 360, 'w' => 48, 'h' => 100, 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 200]],
            ],
            'triggers' => [],
            'script' => "on(\"start\") {\n  ui.toast(\"红岩峡谷出发！A/D 移动，空格跳跃\");\n}\non(\"goal\") {\n  leaderboard.submit(\"main\");\n  ui.dialog(\"恭喜抵达峡谷终点！得分已记录。\");\n}\n",
        ];
    }

    private static function scene2dTopdown(): array
    {
        return [
            'version' => 1,
            'mode' => '2d',
            'world' => [
                'skyColor' => '#eef2f9',
                'groundColor' => '#dfe7f5',
                'gravity' => 0,
                'width' => 1280,
                'height' => 860,
            ],
            'camera' => [
                'mode' => 'top_down',
                'allowSwitch' => false,
                'zoom' => 1.0,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 290,
                'jumpForce' => 0,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                ['id' => 'td_spawn', 'name' => '入口', 'type' => 'spawn', 'x' => 100, 'y' => 100, 'w' => 48, 'h' => 48, 'color' => '#1873d3', 'collider' => false],
                ['id' => 'w_top', 'name' => '北墙', 'type' => 'platform', 'x' => 0, 'y' => 0, 'w' => 1280, 'h' => 32, 'color' => '#3f5065', 'collider' => true],
                ['id' => 'w_bot', 'name' => '南墙', 'type' => 'platform', 'x' => 0, 'y' => 828, 'w' => 1280, 'h' => 32, 'color' => '#3f5065', 'collider' => true],
                ['id' => 'w_l', 'name' => '西墙', 'type' => 'platform', 'x' => 0, 'y' => 0, 'w' => 32, 'h' => 860, 'color' => '#3f5065', 'collider' => true],
                ['id' => 'w_r', 'name' => '东墙', 'type' => 'platform', 'x' => 1248, 'y' => 0, 'w' => 32, 'h' => 860, 'color' => '#3f5065', 'collider' => true],
                ['id' => 'm1', 'name' => '隔断墙 1', 'type' => 'platform', 'x' => 280, 'y' => 32, 'w' => 36, 'h' => 540, 'color' => '#54667d', 'collider' => true],
                ['id' => 'm2', 'name' => '隔断墙 2', 'type' => 'platform', 'x' => 580, 'y' => 260, 'w' => 36, 'h' => 568, 'color' => '#54667d', 'collider' => true],
                ['id' => 'm3', 'name' => '隔断墙 3', 'type' => 'platform', 'x' => 880, 'y' => 32, 'w' => 36, 'h' => 540, 'color' => '#54667d', 'collider' => true],
                ['id' => 'trap1', 'name' => '地刺机关 1', 'type' => 'hazard', 'x' => 410, 'y' => 360, 'w' => 80, 'h' => 80, 'color' => '#d93829', 'collider' => false],
                ['id' => 'trap2', 'name' => '地刺机关 2', 'type' => 'hazard', 'x' => 700, 'y' => 420, 'w' => 80, 'h' => 80, 'color' => '#d93829', 'collider' => false],
                ['id' => 'gem1', 'name' => '秘境宝石 1', 'type' => 'coin', 'x' => 140, 'y' => 680, 'w' => 34, 'h' => 34, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'gem2', 'name' => '秘境宝石 2', 'type' => 'coin', 'x' => 440, 'y' => 130, 'w' => 34, 'h' => 34, 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'gem3', 'name' => '秘境宝石 3', 'type' => 'coin', 'x' => 730, 'y' => 700, 'w' => 34, 'h' => 34, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'td_goal', 'name' => '撤离传送阵', 'type' => 'goal', 'x' => 1060, 'y' => 140, 'w' => 64, 'h' => 64, 'color' => '#0f7661', 'collider' => false, 'props' => ['bonus' => 250]],
            ],
            'triggers' => [],
            'script' => "on(\"start\") {\n  ui.toast(\"使用 WASD / 方向键探索地牢，收集宝石并抵达传送阵！\");\n}\non(\"goal\") {\n  leaderboard.submit(\"main\");\n  ui.dialog(\"成功携宝撤离秘境！\");\n}\n",
        ];
    }

    private static function scene3dBlank(): array
    {
        return [
            'version' => 1,
            'mode' => '3d',
            'world' => [
                'skyColor' => '#d8ebff',
                'fogColor' => '#d8ebff',
                'fogDensity' => 0.004,
                'ambientColor' => '#e8f3ff',
                'ambientIntensity' => 0.85,
                'sunColor' => '#ffffff',
                'sunIntensity' => 1.1,
                'gravity' => -22,
                'fallResetY' => -15,
            ],
            'camera' => [
                'mode' => 'third_person',
                'allowSwitch' => true,
                'distance' => 9.5,
                'height' => 4.0,
                'fov' => 60,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 8.0,
                'jumpForce' => 10.5,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                ['id' => 'floor_1', 'name' => '基础地面', 'type' => 'box', 'position' => [0, -0.5, 0], 'rotation' => [0, 0, 0], 'scale' => [28, 1, 28], 'color' => '#dce8f5', 'collider' => true],
                ['id' => 'spawn_1', 'name' => '玩家出生点', 'type' => 'spawn', 'position' => [0, 0.1, 0], 'rotation' => [0, 0, 0], 'scale' => [4, 0.3, 4], 'color' => '#1873d3', 'collider' => true],
            ],
            'triggers' => [],
            'script' => "on(\"start\") {\n  ui.toast(\"欢迎来到你的 3D 新世界！\");\n}\n",
        ];
    }

    private static function scene2dBlank(): array
    {
        return [
            'version' => 1,
            'mode' => '2d',
            'world' => [
                'skyColor' => '#ebf4ff',
                'groundColor' => '#2d6a3e',
                'gravity' => 1300,
                'width' => 1600,
                'height' => 720,
            ],
            'camera' => [
                'mode' => 'side_2d',
                'allowSwitch' => false,
                'zoom' => 1.0,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 300,
                'jumpForce' => 560,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                ['id' => 'spawn_2d', 'name' => '出生点', 'type' => 'spawn', 'x' => 120, 'y' => 480, 'w' => 48, 'h' => 48, 'color' => '#1873d3', 'collider' => false],
                ['id' => 'floor_2d', 'name' => '基础地面', 'type' => 'platform', 'x' => 0, 'y' => 540, 'w' => 1200, 'h' => 160, 'color' => '#2d6a3e', 'collider' => true],
            ],
            'triggers' => [],
            'script' => "on(\"start\") {\n  ui.toast(\"欢迎来到你的 2D 新舞台！\");\n}\n",
        ];
    }
}
