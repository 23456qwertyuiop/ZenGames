<?php
declare(strict_types=1);

final class ZenGamesTemplates
{
    public static function listTemplates(): array
    {
        return [
            '3d_obby' => [
                'id' => '3d_obby',
                'name' => '3D 天空跑酷',
                'engine_mode' => '3d',
                'category' => 'parkour',
                'camera_mode' => 'third_person',
                'cover_color' => '#1873d3',
                'summary' => '第三人称 3D 浮空跑酷，含检查点、连跳弹跳板、双移动浮桥、激光段与云端终点塔。',
            ],
            '3d_plaza' => [
                'id' => '3d_plaza',
                'name' => '3D 开放广场',
                'engine_mode' => '3d',
                'category' => 'adventure',
                'camera_mode' => 'third_person',
                'cover_color' => '#0f7661',
                'summary' => '海港探索大厅，含灯塔、喷泉、集市摊位、双 NPC、屋顶跑酷与 8 颗能量晶体。',
            ],
            '2d_platformer' => [
                'id' => '2d_platformer',
                'name' => '2D 横版跳跃',
                'engine_mode' => '2d',
                'category' => 'arcade',
                'camera_mode' => 'side_2d',
                'cover_color' => '#b84a27',
                'summary' => '双路线 2D 峡谷闯关，含高空彩蛋路、双弹簧板、缆车平台与检查点。',
            ],
            '2d_topdown' => [
                'id' => '2d_topdown',
                'name' => '2D 俯视地牢',
                'engine_mode' => '2d',
                'category' => 'puzzle',
                'camera_mode' => 'top_down',
                'cover_color' => '#6750a4',
                'summary' => '多密室俯视角地牢，含巡逻移动机关、守门 NPC、6 颗宝石与撤离传送阵。',
            ],
            '3d_blank' => [
                'id' => '3d_blank',
                'name' => '空白 3D 世界',
                'engine_mode' => '3d',
                'category' => 'sandbox',
                'camera_mode' => 'third_person',
                'cover_color' => '#3f5065',
                'summary' => '干净的 3D 地板、出生点与统一第三人称角色。',
            ],
            '2d_blank' => [
                'id' => '2d_blank',
                'name' => '空白 2D 舞台',
                'engine_mode' => '2d',
                'category' => 'sandbox',
                'camera_mode' => 'side_2d',
                'cover_color' => '#2d6a3e',
                'summary' => '干净的 2D 地面与出生点。',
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
                'summary' => '3D 浮空跑酷：彩虹阶梯、双移动浮桥、激光走廊与双段超能弹跳，直冲云顶神殿。',
                'description' => '穿越彩虹跳台、双移动浮桥、激光熔岩桥与双连弹跳板，收集 7 枚星币登上云顶神殿传送门。支持多人联机竞速与实时排行榜。',
                'engine_mode' => '3d',
                'category' => 'parkour',
                'camera_mode' => 'third_person',
                'tags' => '3D,跑酷,Obby,联机',
                'cover_color' => '#1873d3',
                'is_featured' => 1,
                'seed_plays' => 128,
                'seed_likes' => 36,
                'scene' => self::scene3dObby(),
                'seed_db' => [
                    'kv' => [
                        ['scope' => 'global', 'key' => 'motd', 'value' => '登上云顶神殿传送门即可刷新排行榜！'],
                    ],
                    'leaderboard' => [
                        ['board' => 'main', 'player_key' => 'seed_1', 'player_name' => '云端行者', 'score' => 1250],
                        ['board' => 'main', 'player_key' => 'seed_2', 'player_name' => '星海工匠', 'score' => 1050],
                        ['board' => 'main', 'player_key' => 'seed_3', 'player_name' => '蓝天试玩员', 'score' => 850],
                    ],
                ],
            ],
            [
                'slug' => 'official-zen-plaza',
                'title' => '星港探索广场',
                'summary' => '3D 海港社交广场：喷泉、集市、工坊屋顶与观海灯塔，收集全部 8 颗能量晶体。',
                'description' => '开放式 3D 海港大厅，支持多人同屏漫步聊天。探索中心喷泉、工坊屋顶、海港集市与灯塔塔顶，收集全部 8 颗能量晶体。',
                'engine_mode' => '3d',
                'category' => 'adventure',
                'camera_mode' => 'third_person',
                'tags' => '3D,探索,广场,联机',
                'cover_color' => '#0f7661',
                'is_featured' => 1,
                'seed_plays' => 96,
                'seed_likes' => 29,
                'scene' => self::scene3dPlaza(),
                'seed_db' => [
                    'kv' => [
                        ['scope' => 'global', 'key' => 'plaza_welcome', 'value' => '星港广场已开放，找到全部 8 颗能量晶体！'],
                    ],
                    'leaderboard' => [
                        ['board' => 'main', 'player_key' => 'seed_p1', 'player_name' => '灯塔守望者', 'score' => 950],
                        ['board' => 'main', 'player_key' => 'seed_p2', 'player_name' => '海风漫步者', 'score' => 650],
                    ],
                ],
            ],
            [
                'slug' => 'official-pixel-canyon',
                'title' => '像素峡谷大冒险',
                'summary' => '2D 双路线峡谷跳跃：高空隐藏金币路、双弹簧飞跃与缆车吊桥，冲向终点旗。',
                'description' => '上下双路线设计的 2D 平台闯关。可走稳妥峡谷主路，也可借弹簧登上高空云台收集额外金币，支持多人联机同屏闯关。',
                'engine_mode' => '2d',
                'category' => 'arcade',
                'camera_mode' => 'side_2d',
                'tags' => '2D,横版,平台跳跃,联机',
                'cover_color' => '#b84a27',
                'is_featured' => 1,
                'seed_plays' => 84,
                'seed_likes' => 24,
                'scene' => self::scene2dPlatformer(),
                'seed_db' => [
                    'kv' => [
                        ['scope' => 'global', 'key' => 'stage_name', 'value' => '红岩峡谷双路线'],
                    ],
                    'leaderboard' => [
                        ['board' => 'main', 'player_key' => 'seed_c1', 'player_name' => '峡谷飞侠', 'score' => 1050],
                        ['board' => 'main', 'player_key' => 'seed_c2', 'player_name' => '像素先锋', 'score' => 750],
                    ],
                ],
            ],
            [
                'slug' => 'official-dungeon-quest',
                'title' => '秘境地牢寻宝',
                'summary' => '2D 俯视地牢迷宫：躲避巡逻机关、深入四座密室收集 6 颗宝石并成功撤离。',
                'description' => '俯视角 2D 迷宫探险，包含巡逻移动机关、守门向导 NPC 与 6 颗秘境宝石。支持摇杆 360° 灵活走位与多人联机合作探险。',
                'engine_mode' => '2d',
                'category' => 'puzzle',
                'camera_mode' => 'top_down',
                'tags' => '2D,俯视角,地牢,联机',
                'cover_color' => '#6750a4',
                'is_featured' => 0,
                'seed_plays' => 62,
                'seed_likes' => 19,
                'scene' => self::scene2dTopdown(),
                'seed_db' => [
                    'leaderboard' => [
                        ['board' => 'main', 'player_key' => 'seed_d1', 'player_name' => '秘境学者', 'score' => 1150],
                    ],
                ],
            ],
        ];
    }

    private static function scene3dObby(): array
    {
        return [
            'version' => 2,
            'mode' => '3d',
            'multiplayer' => ['enabled' => true, 'enableChat' => true, 'maxPlayers' => 16],
            'world' => [
                'skyColor' => '#c7e3ff',
                'fogColor' => '#c7e3ff',
                'fogDensity' => 0.0055,
                'ambientColor' => '#e6f2ff',
                'ambientIntensity' => 0.88,
                'sunColor' => '#fff8ea',
                'sunIntensity' => 1.2,
                'gravity' => -23,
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
                'speed' => 8.8,
                'jumpForce' => 11.6,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                // 起始浮岛与迎宾拱门
                ['id' => 'spawn_1', 'name' => '云港起点岛', 'type' => 'spawn', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [8, 1.2, 8], 'color' => '#eef6ff', 'collider' => true],
                ['id' => 'arch_l', 'name' => '起点柱左', 'type' => 'cylinder', 'position' => [-3.2, 2.4, -3.2], 'rotation' => [0, 0, 0], 'scale' => [0.65, 3.8, 0.65], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'arch_r', 'name' => '起点柱右', 'type' => 'cylinder', 'position' => [3.2, 2.4, -3.2], 'rotation' => [0, 0, 0], 'scale' => [0.65, 3.8, 0.65], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'arch_top', 'name' => '起点门楣', 'type' => 'box', 'position' => [0, 4.4, -3.2], 'rotation' => [0, 0, 0], 'scale' => [7.2, 0.6, 0.8], 'color' => '#f5b301', 'collider' => false],
                ['id' => 'tree_s1', 'name' => '云岛松树', 'type' => 'tree', 'position' => [-3, 0.6, 2.6], 'rotation' => [0, 0, 0], 'scale' => [0.9, 0.9, 0.9], 'color' => '#2d6a3e', 'collider' => false],
                ['id' => 'npc_start', 'name' => '云端裁判', 'type' => 'npc', 'position' => [2.6, 0.6, 1.6], 'rotation' => [0, -0.6, 0], 'scale' => [1, 1, 1], 'color' => '#1873d3', 'collider' => true, 'props' => ['dialog' => '前方的彩虹阶梯与弹跳板通往云顶神殿！收集全部 7 枚星币可冲刺最高分。']],
                // 第一段：彩虹阶梯
                ['id' => 'p_1', 'name' => '天蓝跳台', 'type' => 'box', 'position' => [0, 0.6, -7.2], 'rotation' => [0, 0, 0], 'scale' => [4.0, 0.8, 3.6], 'color' => '#2b86e6', 'collider' => true],
                ['id' => 'coin_1', 'name' => '星币 1', 'type' => 'coin', 'position' => [0, 2.1, -7.2], 'rotation' => [0, 0, 0], 'scale' => [0.95, 0.95, 0.95], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'p_2', 'name' => '碧绿跳台', 'type' => 'box', 'position' => [3.2, 1.4, -12.4], 'rotation' => [0, 0, 0], 'scale' => [3.8, 0.8, 3.6], 'color' => '#0f7661', 'collider' => true],
                ['id' => 'p_3', 'name' => '琥珀跳台', 'type' => 'box', 'position' => [-1.8, 2.2, -17.5], 'rotation' => [0, 0, 0], 'scale' => [3.8, 0.8, 3.6], 'color' => '#e08e00', 'collider' => true],
                ['id' => 'coin_2', 'name' => '星币 2', 'type' => 'coin', 'position' => [-1.8, 3.7, -17.5], 'rotation' => [0, 0, 0], 'scale' => [0.95, 0.95, 0.95], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 100]],
                // 第二段：双移动浮桥
                ['id' => 'mov_1', 'name' => '移动浮桥 A', 'type' => 'moving', 'position' => [0, 2.5, -23.5], 'rotation' => [0, 0, 0], 'scale' => [4.2, 0.7, 3.8], 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 3.8, 'speed' => 1.35]],
                ['id' => 'coin_3', 'name' => '星币 3', 'type' => 'coin', 'position' => [0, 4.1, -23.5], 'rotation' => [0, 0, 0], 'scale' => [0.95, 0.95, 0.95], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'mov_2', 'name' => '升降云梯', 'type' => 'moving', 'position' => [0, 3.6, -29.5], 'rotation' => [0, 0, 0], 'scale' => [4.0, 0.7, 3.8], 'color' => '#7c5cbf', 'collider' => true, 'props' => ['axis' => 'y', 'range' => 1.6, 'speed' => 1.4]],
                // 检查点 1
                ['id' => 'cp_1', 'name' => '云中检查点', 'type' => 'checkpoint', 'position' => [0, 4.2, -36.5], 'rotation' => [0, 0, 0], 'scale' => [6.8, 1.0, 6.2], 'color' => '#0f7661', 'collider' => true],
                ['id' => 'tree_cp', 'name' => '检查点绿树', 'type' => 'tree', 'position' => [2.4, 4.7, -37.2], 'rotation' => [0, 0, 0], 'scale' => [0.9, 0.9, 0.9], 'color' => '#2d6a3e', 'collider' => false],
                // 第三段：激光走廊
                ['id' => 'haz_bridge', 'name' => '黑曜激光桥', 'type' => 'box', 'position' => [0, 4.2, -46.5], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.8, 12.5], 'color' => '#25303b', 'collider' => true],
                ['id' => 'lava_1', 'name' => '激光带 1', 'type' => 'hazard', 'position' => [0, 4.85, -43.0], 'rotation' => [0, 0, 0], 'scale' => [5.4, 0.45, 1.1], 'color' => '#d93829', 'collider' => false],
                ['id' => 'coin_4', 'name' => '星币 4', 'type' => 'coin', 'position' => [0, 6.2, -46.5], 'rotation' => [0, 0, 0], 'scale' => [0.95, 0.95, 0.95], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'lava_2', 'name' => '激光带 2', 'type' => 'hazard', 'position' => [0, 4.85, -46.5], 'rotation' => [0, 0, 0], 'scale' => [5.4, 0.45, 1.1], 'color' => '#d93829', 'collider' => false],
                ['id' => 'lava_3', 'name' => '激光带 3', 'type' => 'hazard', 'position' => [0, 4.85, -50.2], 'rotation' => [0, 0, 0], 'scale' => [5.4, 0.45, 1.1], 'color' => '#d93829', 'collider' => false],
                // 第四段：双段连跳弹跳链
                ['id' => 'bounce_1', 'name' => '超能弹跳板 1', 'type' => 'bounce', 'position' => [0, 4.6, -56.0], 'rotation' => [0, 0, 0], 'scale' => [4.0, 0.6, 4.0], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 17.5]],
                ['id' => 'coin_5', 'name' => '高空星币', 'type' => 'coin', 'position' => [0, 9.5, -60.5], 'rotation' => [0, 0, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 200]],
                ['id' => 'p_mid_air', 'name' => '浮空停机台', 'type' => 'checkpoint', 'position' => [0, 8.6, -64.5], 'rotation' => [0, 0, 0], 'scale' => [5.4, 0.9, 5.4], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'bounce_2', 'name' => '超能弹跳板 2', 'type' => 'bounce', 'position' => [0, 9.2, -70.5], 'rotation' => [0, 0, 0], 'scale' => [3.8, 0.6, 3.8], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 18.5]],
                // 终点：云顶神殿
                ['id' => 'p_high', 'name' => '云顶神殿广场', 'type' => 'box', 'position' => [0, 14.2, -79.5], 'rotation' => [0, 0, 0], 'scale' => [10.0, 1.2, 10.0], 'color' => '#ffffff', 'collider' => true],
                ['id' => 'pillar_l', 'name' => '神殿柱左', 'type' => 'cylinder', 'position' => [-3.6, 17.0, -82.5], 'rotation' => [0, 0, 0], 'scale' => [0.8, 4.6, 0.8], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'pillar_r', 'name' => '神殿柱右', 'type' => 'cylinder', 'position' => [3.6, 17.0, -82.5], 'rotation' => [0, 0, 0], 'scale' => [0.8, 4.6, 0.8], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'coin_6', 'name' => '神殿星币左', 'type' => 'coin', 'position' => [-2.2, 16.0, -77.5], 'rotation' => [0, 0, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'coin_7', 'name' => '神殿星币右', 'type' => 'coin', 'position' => [2.2, 16.0, -77.5], 'rotation' => [0, 0, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'summit_light', 'name' => '神殿圣光', 'type' => 'light', 'position' => [0, 18.5, -82.0], 'rotation' => [0, 0, 0], 'scale' => [0.6, 0.6, 0.6], 'color' => '#ffe899', 'collider' => false, 'props' => ['intensity' => 2.5, 'distance' => 26]],
                ['id' => 'goal_1', 'name' => '云顶传送门', 'type' => 'goal', 'position' => [0, 16.6, -82.5], 'rotation' => [0, 0, 0], 'scale' => [3.0, 3.6, 1.0], 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 400]],
            ],
            'triggers' => [
                ['id' => 'tr_2', 'event' => 'onGoal', 'target' => 'goal_1', 'action' => 'submitLeaderboard', 'value' => 'main'],
            ],
            'script' => "on(\"collect\") {\n  audio.play(\"coin\");\n}\non(\"goal\") {\n  leaderboard.submit(\"main\");\n  db.set(\"player\", \"obby_cleared\", \"true\");\n  ui.dialog(\"通关云顶神殿！成绩已写入云端排行榜。\");\n}\n",
        ];
    }

    private static function scene3dPlaza(): array
    {
        return [
            'version' => 2,
            'mode' => '3d',
            'multiplayer' => ['enabled' => true, 'enableChat' => true, 'maxPlayers' => 24],
            'world' => [
                'skyColor' => '#d2eaff',
                'fogColor' => '#d2eaff',
                'fogDensity' => 0.004,
                'ambientColor' => '#eef6ff',
                'ambientIntensity' => 0.9,
                'sunColor' => '#fff9eb',
                'sunIntensity' => 1.15,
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
                'speed' => 9.0,
                'jumpForce' => 11.2,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                ['id' => 'ground', 'name' => '星港石板广场', 'type' => 'box', 'position' => [0, -0.5, 0], 'rotation' => [0, 0, 0], 'scale' => [54, 1, 54], 'color' => '#dceaf7', 'collider' => true],
                ['id' => 'road_ns', 'name' => '南北林荫道', 'type' => 'box', 'position' => [0, 0.02, 0], 'rotation' => [0, 0, 0], 'scale' => [6, 0.08, 48], 'color' => '#ffffff', 'collider' => false],
                ['id' => 'road_ew', 'name' => '东西海港道', 'type' => 'box', 'position' => [0, 0.02, 0], 'rotation' => [0, 0, 0], 'scale' => [48, 0.08, 6], 'color' => '#ffffff', 'collider' => false],
                ['id' => 'spawn_plaza', 'name' => '海港迎宾台', 'type' => 'spawn', 'position' => [0, 0.12, 13], 'rotation' => [0, 0, 0], 'scale' => [5.2, 0.35, 5.2], 'color' => '#1873d3', 'collider' => true],
                // 中心喷泉
                ['id' => 'fountain_base', 'name' => '中心水池台', 'type' => 'cylinder', 'position' => [0, 0.5, 0], 'rotation' => [0, 0, 0], 'scale' => [7.2, 1.0, 7.2], 'color' => '#66baf6', 'collider' => true],
                ['id' => 'fountain_mid', 'name' => '喷泉二层台', 'type' => 'cylinder', 'position' => [0, 1.5, 0], 'rotation' => [0, 0, 0], 'scale' => [3.6, 1.0, 3.6], 'color' => '#eef6ff', 'collider' => true],
                ['id' => 'fountain_core', 'name' => '星港纪念柱', 'type' => 'cylinder', 'position' => [0, 3.2, 0], 'rotation' => [0, 0, 0], 'scale' => [1.3, 3.2, 1.3], 'color' => '#1873d3', 'collider' => true],
                // 双 NPC
                ['id' => 'npc_guide', 'name' => '星港向导', 'type' => 'npc', 'position' => [4.0, 0.1, 10.5], 'rotation' => [0, -0.5, 0], 'scale' => [1, 1, 1], 'color' => '#0f7661', 'collider' => true, 'props' => ['dialog' => '广场四周、工坊屋顶、集市和灯塔顶部分布着 8 颗能量晶体！踩绿色弹跳垫可以直接飞上屋顶。']],
                ['id' => 'npc_keeper', 'name' => '灯塔守望员', 'type' => 'npc', 'position' => [12.5, 0.1, -4.5], 'rotation' => [0, 0.4, 0], 'scale' => [1, 1, 1], 'color' => '#b84a27', 'collider' => true, 'props' => ['dialog' => '沿着台阶或踩弹跳板登上灯塔顶层，那里藏着 200 分黄金晶体！']],
                // 西侧创作者工坊建筑 + 弹跳登顶
                ['id' => 'house_1', 'name' => '创作者工坊', 'type' => 'box', 'position' => [-14, 3.2, -5], 'rotation' => [0, 0, 0], 'scale' => [9, 6.4, 9], 'color' => '#faf3ea', 'collider' => true],
                ['id' => 'house_1_roof', 'name' => '工坊红顶', 'type' => 'box', 'position' => [-14, 6.8, -5], 'rotation' => [0, 0, 0], 'scale' => [10.2, 0.9, 10.2], 'color' => '#b84a27', 'collider' => true],
                ['id' => 'bounce_house', 'name' => '工坊弹跳垫', 'type' => 'bounce', 'position' => [-7.5, 0.3, -5], 'rotation' => [0, 0, 0], 'scale' => [2.8, 0.5, 2.8], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 17.5]],
                // 东侧观海灯塔
                ['id' => 'tower_1', 'name' => '灯塔基座', 'type' => 'box', 'position' => [15, 2.5, -12], 'rotation' => [0, 0, 0], 'scale' => [7, 5, 7], 'color' => '#ffffff', 'collider' => true],
                ['id' => 'step_1', 'name' => '灯塔阶梯 1', 'type' => 'box', 'position' => [9.5, 1.5, -12], 'rotation' => [0, 0, 0], 'scale' => [3.4, 0.6, 3.4], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'step_2', 'name' => '灯塔阶梯 2', 'type' => 'box', 'position' => [9.5, 3.2, -8.2], 'rotation' => [0, 0, 0], 'scale' => [3.4, 0.6, 3.4], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'tower_2', 'name' => '灯塔观景层', 'type' => 'box', 'position' => [15, 6.2, -12], 'rotation' => [0, 0, 0], 'scale' => [5.2, 2.6, 5.2], 'color' => '#1873d3', 'collider' => true],
                ['id' => 'tower_top', 'name' => '灯塔信标台', 'type' => 'cylinder', 'position' => [15, 8.6, -12], 'rotation' => [0, 0, 0], 'scale' => [3.2, 2.2, 3.2], 'color' => '#ffffff', 'collider' => true],
                ['id' => 'tower_light', 'name' => '灯塔光束', 'type' => 'light', 'position' => [15, 10.6, -12], 'rotation' => [0, 0, 0], 'scale' => [0.7, 0.7, 0.7], 'color' => '#ffe899', 'collider' => false, 'props' => ['intensity' => 3.0, 'distance' => 32]],
                ['id' => 'bounce_tower', 'name' => '灯塔速升垫', 'type' => 'bounce', 'position' => [15, 5.3, -6.5], 'rotation' => [0, 0, 0], 'scale' => [2.8, 0.5, 2.8], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 17]],
                // 海港集市摊位
                ['id' => 'stall_1', 'name' => '蓝顶集市摊', 'type' => 'box', 'position' => [14, 1.2, 11], 'rotation' => [0, 0, 0], 'scale' => [5, 2.4, 3.2], 'color' => '#2b86e6', 'collider' => true],
                ['id' => 'stall_2', 'name' => '橙顶集市摊', 'type' => 'box', 'position' => [-14, 1.2, 11], 'rotation' => [0, 0, 0], 'scale' => [5, 2.4, 3.2], 'color' => '#e08e00', 'collider' => true],
                ['id' => 'sky_bridge', 'name' => '高空观景浮桥', 'type' => 'moving', 'position' => [0, 7.6, -10], 'rotation' => [0, 0, 0], 'scale' => [4.5, 0.6, 3.2], 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 6.5, 'speed' => 1.0]],
                // 树木景观
                ['id' => 'tree_1', 'name' => '南园绿树', 'type' => 'tree', 'position' => [-9, 0, 14], 'rotation' => [0, 0, 0], 'scale' => [1.2, 1.2, 1.2], 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'tree_2', 'name' => '东园绿树', 'type' => 'tree', 'position' => [11, 0, 16], 'rotation' => [0, 0, 0], 'scale' => [1.3, 1.3, 1.3], 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'tree_3', 'name' => '北园绿树 1', 'type' => 'tree', 'position' => [-13, 0, -17], 'rotation' => [0, 0, 0], 'scale' => [1.4, 1.4, 1.4], 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'tree_4', 'name' => '北园绿树 2', 'type' => 'tree', 'position' => [4, 0, -19], 'rotation' => [0, 0, 0], 'scale' => [1.2, 1.2, 1.2], 'color' => '#2d6a3e', 'collider' => true],
                // 8 颗能量晶体
                ['id' => 'c1', 'name' => '喷泉晶体', 'type' => 'coin', 'position' => [0, 5.5, 0], 'rotation' => [0, 0, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'c2', 'name' => '工坊屋顶晶体', 'type' => 'coin', 'position' => [-14, 8.2, -5], 'rotation' => [0, 0, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'c3', 'name' => '灯塔黄金晶体', 'type' => 'coin', 'position' => [15, 10.6, -12], 'rotation' => [0, 0, 0], 'scale' => [1.2, 1.2, 1.2], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 250]],
                ['id' => 'c4', 'name' => '西集市晶体', 'type' => 'coin', 'position' => [-14, 3.4, 11], 'rotation' => [0, 0, 0], 'scale' => [0.95, 0.95, 0.95], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'c5', 'name' => '东集市晶体', 'type' => 'coin', 'position' => [14, 3.4, 11], 'rotation' => [0, 0, 0], 'scale' => [0.95, 0.95, 0.95], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'c6', 'name' => '浮桥高空晶体', 'type' => 'coin', 'position' => [0, 9.2, -10], 'rotation' => [0, 0, 0], 'scale' => [1.05, 1.05, 1.05], 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 200]],
                ['id' => 'c7', 'name' => '林荫道晶体', 'type' => 'coin', 'position' => [0, 1.6, -18], 'rotation' => [0, 0, 0], 'scale' => [0.95, 0.95, 0.95], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'c8', 'name' => '迎宾大道晶体', 'type' => 'coin', 'position' => [-19, 1.6, 0], 'rotation' => [0, 0, 0], 'scale' => [0.95, 0.95, 0.95], 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 100]],
            ],
            'triggers' => [],
            'script' => "on(\"collect\") {\n  audio.play(\"coin\");\n  leaderboard.submit(\"main\");\n}\n",
        ];
    }

    private static function scene2dPlatformer(): array
    {
        return [
            'version' => 2,
            'mode' => '2d',
            'multiplayer' => ['enabled' => true, 'enableChat' => true, 'maxPlayers' => 16],
            'world' => [
                'skyColor' => '#e3f1ff',
                'groundColor' => '#2d6a3e',
                'gravity' => 1320,
                'width' => 2800,
                'height' => 760,
            ],
            'camera' => [
                'mode' => 'side_2d',
                'allowSwitch' => false,
                'zoom' => 1.0,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 330,
                'jumpForce' => 600,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                ['id' => 'sp2d', 'name' => '出发点', 'type' => 'spawn', 'x' => 70, 'y' => 530, 'w' => 48, 'h' => 48, 'color' => '#1873d3', 'collider' => false],
                ['id' => 'g1', 'name' => '起始草地', 'type' => 'platform', 'x' => 0, 'y' => 590, 'w' => 440, 'h' => 170, 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'npc2d', 'name' => '峡谷向导', 'type' => 'npc', 'x' => 180, 'y' => 542, 'w' => 38, 'h' => 48, 'color' => '#0f7661', 'collider' => false, 'props' => ['dialog' => '踩绿色弹簧可冲上高空隐藏路线，收集更多金币！']],
                ['id' => 'c2d_1', 'name' => '金币 1', 'type' => 'coin', 'x' => 310, 'y' => 530, 'w' => 30, 'h' => 30, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'lava2d_1', 'name' => '峡谷熔岩 1', 'type' => 'hazard', 'x' => 440, 'y' => 660, 'w' => 280, 'h' => 100, 'color' => '#d93829', 'collider' => false],
                ['id' => 'p2d_1', 'name' => '悬空岩桥', 'type' => 'platform', 'x' => 500, 'y' => 510, 'w' => 150, 'h' => 28, 'color' => '#8f5c00', 'collider' => true],
                ['id' => 'c2d_2', 'name' => '金币 2', 'type' => 'coin', 'x' => 560, 'y' => 455, 'w' => 30, 'h' => 30, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'g2', 'name' => '中段岩台', 'type' => 'platform', 'x' => 720, 'y' => 590, 'w' => 400, 'h' => 170, 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'cp2d_1', 'name' => '峡谷检查点', 'type' => 'checkpoint', 'x' => 810, 'y' => 526, 'w' => 42, 'h' => 64, 'color' => '#0f7661', 'collider' => false],
                ['id' => 'spring_1', 'name' => '超能弹簧 1', 'type' => 'bounce', 'x' => 1010, 'y' => 566, 'w' => 60, 'h' => 24, 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 880]],
                // 上路高空奖励线
                ['id' => 'p2d_hi1', 'name' => '高空云台 1', 'type' => 'platform', 'x' => 1140, 'y' => 280, 'w' => 220, 'h' => 26, 'color' => '#1873d3', 'collider' => true],
                ['id' => 'c2d_hi1', 'name' => '云端金币 1', 'type' => 'coin', 'x' => 1210, 'y' => 228, 'w' => 32, 'h' => 32, 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'c2d_hi2', 'name' => '云端金币 2', 'type' => 'coin', 'x' => 1275, 'y' => 228, 'w' => 32, 'h' => 32, 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'p2d_hi2', 'name' => '高空云台 2', 'type' => 'platform', 'x' => 1480, 'y' => 260, 'w' => 200, 'h' => 26, 'color' => '#1873d3', 'collider' => true],
                ['id' => 'c2d_hi3', 'name' => '云端钻币', 'type' => 'coin', 'x' => 1565, 'y' => 205, 'w' => 34, 'h' => 34, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 200]],
                // 下路稳健缆车线
                ['id' => 'mov2d_1', 'name' => '峡谷缆车 1', 'type' => 'moving', 'x' => 1280, 'y' => 480, 'w' => 150, 'h' => 26, 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 120, 'speed' => 1.6]],
                ['id' => 'c2d_low', 'name' => '下路金币', 'type' => 'coin', 'x' => 1340, 'y' => 425, 'w' => 30, 'h' => 30, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 100]],
                ['id' => 'g_mid', 'name' => '悬崖中转台', 'type' => 'platform', 'x' => 1640, 'y' => 540, 'w' => 320, 'h' => 220, 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'cp2d_2', 'name' => '冲刺检查点', 'type' => 'checkpoint', 'x' => 1710, 'y' => 476, 'w' => 42, 'h' => 64, 'color' => '#0f7661', 'collider' => false],
                ['id' => 'spring_2', 'name' => '超能弹簧 2', 'type' => 'bounce', 'x' => 1870, 'y' => 516, 'w' => 60, 'h' => 24, 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 820]],
                ['id' => 'mov2d_2', 'name' => '升降吊板', 'type' => 'moving', 'x' => 2040, 'y' => 410, 'w' => 150, 'h' => 26, 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'y', 'range' => 70, 'speed' => 1.7]],
                // 终点峰顶
                ['id' => 'g3', 'name' => '峡谷终点峰', 'type' => 'platform', 'x' => 2260, 'y' => 460, 'w' => 540, 'h' => 300, 'color' => '#2d6a3e', 'collider' => true],
                ['id' => 'c2d_4', 'name' => '峰顶金币', 'type' => 'coin', 'x' => 2390, 'y' => 400, 'w' => 34, 'h' => 34, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 200]],
                ['id' => 'goal2d', 'name' => '峡谷终点旗', 'type' => 'goal', 'x' => 2580, 'y' => 350, 'w' => 54, 'h' => 110, 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 300]],
            ],
            'triggers' => [],
            'script' => "on(\"goal\") {\n  leaderboard.submit(\"main\");\n  ui.dialog(\"征服红岩峡谷！成绩已上传排行榜。\");\n}\n",
        ];
    }

    private static function scene2dTopdown(): array
    {
        return [
            'version' => 2,
            'mode' => '2d',
            'multiplayer' => ['enabled' => true, 'enableChat' => true, 'maxPlayers' => 16],
            'world' => [
                'skyColor' => '#eaf0fa',
                'groundColor' => '#dfe7f5',
                'gravity' => 0,
                'width' => 1440,
                'height' => 920,
            ],
            'camera' => [
                'mode' => 'top_down',
                'allowSwitch' => false,
                'zoom' => 1.0,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 310,
                'jumpForce' => 0,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'objects' => [
                ['id' => 'td_spawn', 'name' => '地牢入口', 'type' => 'spawn', 'x' => 90, 'y' => 90, 'w' => 52, 'h' => 52, 'color' => '#1873d3', 'collider' => false],
                ['id' => 'td_npc', 'name' => '秘境守门人', 'type' => 'npc', 'x' => 180, 'y' => 95, 'w' => 42, 'h' => 48, 'color' => '#0f7661', 'collider' => false, 'props' => ['dialog' => '小心通道里来回巡逻的红色机关！集齐 6 颗宝石后前往东北角撤离阵。']],
                // 外墙
                ['id' => 'w_top', 'name' => '北墙', 'type' => 'platform', 'x' => 0, 'y' => 0, 'w' => 1440, 'h' => 32, 'color' => '#3f5065', 'collider' => true],
                ['id' => 'w_bot', 'name' => '南墙', 'type' => 'platform', 'x' => 0, 'y' => 888, 'w' => 1440, 'h' => 32, 'color' => '#3f5065', 'collider' => true],
                ['id' => 'w_l', 'name' => '西墙', 'type' => 'platform', 'x' => 0, 'y' => 0, 'w' => 32, 'h' => 920, 'color' => '#3f5065', 'collider' => true],
                ['id' => 'w_r', 'name' => '东墙', 'type' => 'platform', 'x' => 1408, 'y' => 0, 'w' => 32, 'h' => 920, 'color' => '#3f5065', 'collider' => true],
                // 内部密室墙体
                ['id' => 'm1', 'name' => '西廊隔墙', 'type' => 'platform', 'x' => 310, 'y' => 32, 'w' => 36, 'h' => 560, 'color' => '#54667d', 'collider' => true],
                ['id' => 'm2', 'name' => '中庭南墙', 'type' => 'platform', 'x' => 640, 'y' => 280, 'w' => 36, 'h' => 608, 'color' => '#54667d', 'collider' => true],
                ['id' => 'm3', 'name' => '东廊隔墙', 'type' => 'platform', 'x' => 980, 'y' => 32, 'w' => 36, 'h' => 580, 'color' => '#54667d', 'collider' => true],
                ['id' => 'm4', 'name' => '密室横隔', 'type' => 'platform', 'x' => 346, 'y' => 420, 'w' => 180, 'h' => 32, 'color' => '#54667d', 'collider' => true],
                ['id' => 'm5', 'name' => '宝库横隔', 'type' => 'platform', 'x' => 1016, 'y' => 420, 'w' => 230, 'h' => 32, 'color' => '#54667d', 'collider' => true],
                // 检查点
                ['id' => 'td_cp', 'name' => '中庭安全点', 'type' => 'checkpoint', 'x' => 470, 'y' => 120, 'w' => 52, 'h' => 52, 'color' => '#0f7661', 'collider' => false],
                // 巡逻移动机关（水平与垂直巡逻）
                ['id' => 'trap1', 'name' => '巡逻机关 1', 'type' => 'hazard', 'x' => 450, 'y' => 620, 'w' => 64, 'h' => 64, 'color' => '#d93829', 'collider' => false, 'props' => ['axis' => 'x', 'range' => 95, 'speed' => 2.1]],
                ['id' => 'trap2', 'name' => '巡逻机关 2', 'type' => 'hazard', 'x' => 790, 'y' => 380, 'w' => 64, 'h' => 64, 'color' => '#d93829', 'collider' => false, 'props' => ['axis' => 'y', 'range' => 150, 'speed' => 1.9]],
                ['id' => 'trap3', 'name' => '巡逻机关 3', 'type' => 'hazard', 'x' => 1160, 'y' => 660, 'w' => 64, 'h' => 64, 'color' => '#d93829', 'collider' => false, 'props' => ['axis' => 'x', 'range' => 120, 'speed' => 2.3]],
                // 6 颗秘境宝石
                ['id' => 'gem1', 'name' => '西南宝石', 'type' => 'coin', 'x' => 150, 'y' => 760, 'w' => 34, 'h' => 34, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'gem2', 'name' => '密室蓝宝石', 'type' => 'coin', 'x' => 430, 'y' => 330, 'w' => 34, 'h' => 34, 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'gem3', 'name' => '中庭南宝石', 'type' => 'coin', 'x' => 470, 'y' => 780, 'w' => 34, 'h' => 34, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'gem4', 'name' => '北廊宝石', 'type' => 'coin', 'x' => 810, 'y' => 110, 'w' => 34, 'h' => 34, 'color' => '#00b4d8', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'gem5', 'name' => '南库宝石', 'type' => 'coin', 'x' => 810, 'y' => 760, 'w' => 34, 'h' => 34, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 150]],
                ['id' => 'gem6', 'name' => '东南秘宝', 'type' => 'coin', 'x' => 1280, 'y' => 770, 'w' => 38, 'h' => 38, 'color' => '#f5b301', 'collider' => false, 'props' => ['points' => 250]],
                // 撤离传送阵
                ['id' => 'td_goal', 'name' => '撤离传送阵', 'type' => 'goal', 'x' => 1180, 'y' => 130, 'w' => 72, 'h' => 72, 'color' => '#0f7661', 'collider' => false, 'props' => ['bonus' => 300]],
            ],
            'triggers' => [],
            'script' => "on(\"goal\") {\n  leaderboard.submit(\"main\");\n  ui.dialog(\"携宝安全撤离秘境！\");\n}\n",
        ];
    }

    private static function scene3dBlank(): array
    {
        return [
            'version' => 1,
            'mode' => '3d',
            'multiplayer' => ['enabled' => true, 'enableChat' => true, 'maxPlayers' => 16],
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
            'script' => '',
        ];
    }

    private static function scene2dBlank(): array
    {
        return [
            'version' => 1,
            'mode' => '2d',
            'multiplayer' => ['enabled' => true, 'enableChat' => true, 'maxPlayers' => 16],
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
            'script' => '',
        ];
    }
}
