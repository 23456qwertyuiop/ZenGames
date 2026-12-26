<?php
declare(strict_types=1);

/**
 * 3D 物件变身躲猫猫（Prop Hunt）精制三地图库与 AI 躲藏者/猎人确定性行为模拟
 * - 地图 1：糖果小镇 (candy_town) — 蛋糕钟塔喷泉、双层可进甜品烘焙坊、棒棒糖咖啡街、甜甜圈公园、糖果装卸仓库
 * - 地图 2：星际基地 (space_base) — 发光反应堆塔、双翼高空金属栈桥、北侧舰桥指挥厅、休眠能源舱、星际集装箱迷宫
 * - 地图 3：奇幻花园 (magic_garden) — 千年荧光古树树屋、北苑玫瑰石柱花廊、皇家树篱迷宫、荧光巨菇溪流林
 * - 每张地图具备独立立体动线、45+ 静态道具、16 个经防碰撞校验的专属 AI 躲藏点及无障碍巡逻环网
 */
final class RankedTracks
{
    public const PROP_TYPES = [
        'prop_crate',
        'prop_barrel',
        'prop_chair',
        'prop_bush',
        'prop_lamp',
        'prop_mushroom',
    ];

    public static function propLabels(string $trackId = 'candy_town'): array
    {
        return match ($trackId) {
            'space_base' => [
                'prop_crate' => '合金货箱',
                'prop_barrel' => '能量罐',
                'prop_chair' => '控制椅',
                'prop_bush' => '生态绿植',
                'prop_lamp' => '信标灯',
                'prop_mushroom' => '磁浮墩',
            ],
            'magic_garden' => [
                'prop_crate' => '园艺木箱',
                'prop_barrel' => '橡木桶',
                'prop_chair' => '花园木椅',
                'prop_bush' => '修剪灌木',
                'prop_lamp' => '萤火石灯',
                'prop_mushroom' => '奇幻彩菇',
            ],
            default => [
                'prop_crate' => '糖果礼箱',
                'prop_barrel' => '奶油圆桶',
                'prop_chair' => '甜品座椅',
                'prop_bush' => '果树球丛',
                'prop_lamp' => '街角路灯',
                'prop_mushroom' => '彩菇坐墩',
            ],
        };
    }

    public static function propPalette(string $trackId): array
    {
        return match ($trackId) {
            'space_base' => [
                'prop_crate' => '#3b82f6',
                'prop_barrel' => '#06b6d4',
                'prop_chair' => '#64748b',
                'prop_bush' => '#10b981',
                'prop_lamp' => '#38bdf8',
                'prop_mushroom' => '#8b5cf6',
            ],
            'magic_garden' => [
                'prop_crate' => '#b4692c',
                'prop_barrel' => '#8b5a2b',
                'prop_chair' => '#a46c38',
                'prop_bush' => '#229954',
                'prop_lamp' => '#f5cb3c',
                'prop_mushroom' => '#e04f5f',
            ],
            default => [
                'prop_crate' => '#f08a24',
                'prop_barrel' => '#ec5b86',
                'prop_chair' => '#2b86e6',
                'prop_bush' => '#2eb872',
                'prop_lamp' => '#f5b301',
                'prop_mushroom' => '#ff5c77',
            ],
        };
    }

    public static function listTracks(): array
    {
        return [
            'candy_town' => [
                'id' => 'candy_town',
                'name' => '糖果小镇',
                'color' => '#ec5b86',
                'props' => self::propLabels('candy_town'),
                'palette' => self::propPalette('candy_town'),
            ],
            'space_base' => [
                'id' => 'space_base',
                'name' => '星际基地',
                'color' => '#1873d3',
                'props' => self::propLabels('space_base'),
                'palette' => self::propPalette('space_base'),
            ],
            'magic_garden' => [
                'id' => 'magic_garden',
                'name' => '奇幻花园',
                'color' => '#14824b',
                'props' => self::propLabels('magic_garden'),
                'palette' => self::propPalette('magic_garden'),
            ],
        ];
    }

    public static function pickRandomTrackId(): string
    {
        $ids = array_keys(self::listTracks());
        return $ids[random_int(0, count($ids) - 1)];
    }

    public static function spawnPosition(string $role, int $slotIdx, string $trackId = 'candy_town'): array
    {
        if ($role === 'seeker') {
            return ['x' => 0.0, 'y' => 0.5, 'z' => 21.0, 'yaw' => 0.0];
        }
        $zBase = $trackId === 'magic_garden' ? 6.5 : 5.5;
        $offsets = [
            ['x' => -3.6, 'z' => $zBase],
            ['x' => -1.2, 'z' => $zBase],
            ['x' => 1.2, 'z' => $zBase],
            ['x' => 3.6, 'z' => $zBase],
            ['x' => 0.0, 'z' => $zBase - 1.8],
        ];
        $o = $offsets[$slotIdx % count($offsets)];
        return ['x' => $o['x'], 'y' => 0.5, 'z' => $o['z'], 'yaw' => 0.0];
    }

    public static function buildScene(string $trackId): array
    {
        return match ($trackId) {
            'space_base' => self::spaceBase(),
            'magic_garden' => self::magicGarden(),
            default => self::candyTown(),
        };
    }

    public static function staticPropPositions(string $trackId): array
    {
        static $cache = [];
        if (isset($cache[$trackId])) {
            return $cache[$trackId];
        }
        $scene = self::buildScene($trackId);
        $list = [];
        foreach ($scene['objects'] as $obj) {
            $t = (string) ($obj['type'] ?? '');
            if (str_starts_with($t, 'prop_')) {
                $pos = $obj['position'] ?? [0, 0.5, 0];
                $list[] = [
                    'type' => $t,
                    'x' => (float) $pos[0],
                    'y' => (float) $pos[1],
                    'z' => (float) $pos[2],
                ];
            }
        }
        $cache[$trackId] = $list;
        return $list;
    }

    /**
     * 每张地图独立的 16 个精调 AI 躲藏点（全部位于真实地面 y=0.5 或二层平台 y=3.02，经防穿模脚本校验与所有实体墙体/道具间距 >= 1.3m）
     */
    public static function hidingSpots(string $trackId): array
    {
        if ($trackId === 'space_base') {
            return [
                // 北侧舰桥指挥厅内部与两侧翼门
                ['x' => -6.8,  'y' => 0.5,  'z' => -19.8, 'yaw' => 0.0,  'prop' => 'prop_chair',    'via' => [[-5.5, 0.5, 3.0], [-5.5, 0.5, -11.5], [-6.8, 0.5, -16.5]]],
                ['x' => 6.8,   'y' => 0.5,  'z' => -19.8, 'yaw' => 0.0,  'prop' => 'prop_chair',    'via' => [[5.5, 0.5, 3.0], [5.5, 0.5, -11.5], [6.8, 0.5, -16.5]]],
                ['x' => -16.5, 'y' => 0.5,  'z' => -20.5, 'yaw' => 1.57, 'prop' => 'prop_crate',    'via' => [[-6.5, 0.5, 1.0], [-11.0, 0.5, -12.5], [-16.5, 0.5, -17.5]]],
                ['x' => 16.5,  'y' => 0.5,  'z' => -20.5, 'yaw' => 0.0,  'prop' => 'prop_barrel',   'via' => [[6.5, 0.5, 1.0], [11.0, 0.5, -12.5], [16.5, 0.5, -17.5]]],
                // 西侧低温休眠能量舱走廊
                ['x' => -21.5, 'y' => 0.5,  'z' => -13.0, 'yaw' => 1.57, 'prop' => 'prop_barrel',   'via' => [[-7.0, 0.5, 2.0], [-14.0, 0.5, -8.5], [-21.5, 0.5, -10.5]]],
                ['x' => -21.5, 'y' => 0.5,  'z' => -3.5,  'yaw' => 0.0,  'prop' => 'prop_lamp',     'via' => [[-7.0, 0.5, 4.5], [-14.5, 0.5, 4.5], [-21.5, 0.5, 1.5]]],
                ['x' => -21.0, 'y' => 0.5,  'z' => 8.5,   'yaw' => 1.57, 'prop' => 'prop_barrel',   'via' => [[-7.5, 0.5, 6.5], [-15.5, 0.5, 8.5]]],
                // 东侧集装箱港迷宫通道
                ['x' => 21.5,  'y' => 0.5,  'z' => -13.0, 'yaw' => 0.0,  'prop' => 'prop_crate',    'via' => [[7.0, 0.5, 2.0], [14.0, 0.5, -8.5], [21.5, 0.5, -10.5]]],
                ['x' => 21.8,  'y' => 0.5,  'z' => -2.0,  'yaw' => 1.57, 'prop' => 'prop_crate',    'via' => [[7.0, 0.5, 4.5], [14.0, 0.5, 4.5], [21.8, 0.5, 3.0]]],
                ['x' => 21.0,  'y' => 0.5,  'z' => 8.8,   'yaw' => 0.0,  'prop' => 'prop_lamp',     'via' => [[7.5, 0.5, 6.5], [15.5, 0.5, 8.8]]],
                // 西南生态培育穹顶 & 东南星舰着陆坪
                ['x' => -19.5, 'y' => 0.5,  'z' => 19.5,  'yaw' => 0.0,  'prop' => 'prop_bush',     'via' => [[-8.5, 0.5, 8.5], [-14.0, 0.5, 16.5]]],
                ['x' => -12.5, 'y' => 0.5,  'z' => 20.5,  'yaw' => 0.78, 'prop' => 'prop_mushroom', 'via' => [[-8.5, 0.5, 9.5], [-11.5, 0.5, 17.5]]],
                ['x' => 19.5,  'y' => 0.5,  'z' => 19.5,  'yaw' => 3.14, 'prop' => 'prop_crate',    'via' => [[8.5, 0.5, 8.5], [14.0, 0.5, 16.5]]],
                ['x' => 12.5,  'y' => 0.5,  'z' => 20.5,  'yaw' => 1.57, 'prop' => 'prop_barrel',   'via' => [[8.5, 0.5, 9.5], [11.5, 0.5, 17.5]]],
                // 东西高空金属栈桥二层 (y = 3.02，经南侧免跳直走阶梯登顶)
                ['x' => -11.5, 'y' => 3.02, 'z' => -4.0,  'yaw' => 1.57, 'prop' => 'prop_lamp',     'via' => [[-9.5, 0.5, 4.8], [-11.5, 0.5, 3.2], [-11.5, 1.76, 0.8], [-11.5, 3.02, -1.8]]],
                ['x' => 11.5,  'y' => 3.02, 'z' => -4.0,  'yaw' => -1.57,'prop' => 'prop_crate',    'via' => [[9.5, 0.5, 4.8], [11.5, 0.5, 3.2], [11.5, 1.76, 0.8], [11.5, 3.02, -1.8]]],
            ];
        }

        if ($trackId === 'magic_garden') {
            return [
                // 北侧玫瑰石柱花廊与温室花房
                ['x' => -13.5, 'y' => 0.5,  'z' => -20.5, 'yaw' => 0.0,  'prop' => 'prop_crate',    'via' => [[-7.0, 0.5, 4.0], [-9.0, 0.5, -13.0], [-13.5, 0.5, -17.5]]],
                ['x' => 13.5,  'y' => 0.5,  'z' => -20.5, 'yaw' => 3.14, 'prop' => 'prop_chair',    'via' => [[7.0, 0.5, 4.0], [9.0, 0.5, -13.0], [13.5, 0.5, -17.5]]],
                ['x' => -21.0, 'y' => 0.5,  'z' => -19.5, 'yaw' => 1.57, 'prop' => 'prop_barrel',   'via' => [[-8.0, 0.5, 2.0], [-16.0, 0.5, -14.5], [-21.0, 0.5, -17.0]]],
                ['x' => 21.0,  'y' => 0.5,  'z' => -19.5, 'yaw' => 0.0,  'prop' => 'prop_bush',     'via' => [[8.0, 0.5, 2.0], [16.0, 0.5, -14.5], [21.0, 0.5, -17.0]]],
                // 西侧皇家树篱迷宫藏匿点
                ['x' => -17.5, 'y' => 0.5,  'z' => -7.8,  'yaw' => 0.0,  'prop' => 'prop_bush',     'via' => [[-8.5, 0.5, 4.0], [-14.0, 0.5, 4.0], [-14.0, 0.5, -7.8]]],
                ['x' => -21.5, 'y' => 0.5,  'z' => 1.5,   'yaw' => 1.57, 'prop' => 'prop_lamp',     'via' => [[-8.5, 0.5, 6.0], [-21.5, 0.5, 6.0]]],
                ['x' => -16.8, 'y' => 0.5,  'z' => 8.5,   'yaw' => 0.0,  'prop' => 'prop_barrel',   'via' => [[-8.5, 0.5, 8.5], [-13.5, 0.5, 8.5]]],
                // 东侧萤火巨菇溪流林
                ['x' => 17.8,  'y' => 0.5,  'z' => -8.0,  'yaw' => 0.0,  'prop' => 'prop_mushroom', 'via' => [[8.5, 0.5, 4.0], [14.5, 0.5, -6.5]]],
                ['x' => 21.5,  'y' => 0.5,  'z' => 1.5,   'yaw' => 1.57, 'prop' => 'prop_mushroom', 'via' => [[9.5, 0.5, 4.5], [19.0, 0.5, 3.5]]],
                ['x' => 17.5,  'y' => 0.5,  'z' => 9.5,   'yaw' => 0.78, 'prop' => 'prop_lamp',     'via' => [[9.0, 0.5, 8.5], [14.5, 0.5, 9.5]]],
                // 西南/东南农夫果园酒桶与石雕区
                ['x' => -20.0, 'y' => 0.5,  'z' => 19.5,  'yaw' => 0.0,  'prop' => 'prop_barrel',   'via' => [[-8.5, 0.5, 11.0], [-15.5, 0.5, 17.0]]],
                ['x' => -12.5, 'y' => 0.5,  'z' => 20.5,  'yaw' => 1.57, 'prop' => 'prop_crate',    'via' => [[-8.5, 0.5, 11.5], [-11.5, 0.5, 18.0]]],
                ['x' => 20.0,  'y' => 0.5,  'z' => 19.5,  'yaw' => 3.14, 'prop' => 'prop_chair',    'via' => [[8.5, 0.5, 11.0], [15.5, 0.5, 17.0]]],
                ['x' => 12.5,  'y' => 0.5,  'z' => 20.5,  'yaw' => 0.0,  'prop' => 'prop_bush',     'via' => [[8.5, 0.5, 11.5], [11.5, 0.5, 18.0]]],
                // 中央古树二层环绕树屋露台 (y = 3.02，经东西两侧树屋阶梯攀登)
                ['x' => -4.2,  'y' => 3.02, 'z' => -5.5,  'yaw' => 1.57, 'prop' => 'prop_mushroom', 'via' => [[-7.2, 0.5, 3.5], [-7.2, 0.5, -2.5], [-5.8, 1.76, -2.5], [-4.2, 3.02, -3.5]]],
                ['x' => 4.2,   'y' => 3.02, 'z' => -5.5,  'yaw' => -1.57,'prop' => 'prop_lamp',     'via' => [[7.2, 0.5, 3.5], [7.2, 0.5, -2.5], [5.8, 1.76, -2.5], [4.2, 3.02, -3.5]]],
            ];
        }

        // 默认地图：candy_town (糖果小镇)
        return [
            // 西北甜品烘焙坊室内与后院
            ['x' => -15.5, 'y' => 0.5,  'z' => -16.0, 'yaw' => 0.0,  'prop' => 'prop_crate',    'via' => [[-8.0, 0.5, 2.0], [-15.5, 0.5, -6.5], [-15.5, 0.5, -13.0]]],
            ['x' => -21.5, 'y' => 0.5,  'z' => -21.0, 'yaw' => 1.57, 'prop' => 'prop_barrel',   'via' => [[-8.0, 0.5, 0.0], [-21.5, 0.5, -6.0], [-21.5, 0.5, -17.0]]],
            ['x' => -10.5, 'y' => 0.5,  'z' => -21.5, 'yaw' => 0.0,  'prop' => 'prop_lamp',     'via' => [[-7.5, 0.5, -4.0], [-8.0, 0.5, -18.5]]],
            // 东北棒棒糖咖啡遮阳街区
            ['x' => 13.5,  'y' => 0.5,  'z' => -19.5, 'yaw' => 3.14, 'prop' => 'prop_chair',    'via' => [[8.0, 0.5, 0.0], [10.5, 0.5, -14.0]]],
            ['x' => 20.5,  'y' => 0.5,  'z' => -18.5, 'yaw' => 0.0,  'prop' => 'prop_mushroom', 'via' => [[8.5, 0.5, -2.0], [16.5, 0.5, -13.5]]],
            ['x' => 21.5,  'y' => 0.5,  'z' => -9.5,  'yaw' => 1.57, 'prop' => 'prop_bush',     'via' => [[9.0, 0.5, 0.0], [18.0, 0.5, -6.0]]],
            ['x' => 14.0,  'y' => 0.5,  'z' => -10.5, 'yaw' => 0.78, 'prop' => 'prop_barrel',   'via' => [[8.5, 0.5, 1.0], [12.5, 0.5, -7.5]]],
            // 西南甜甜圈公园
            ['x' => -20.5, 'y' => 0.5,  'z' => 16.5,  'yaw' => 0.0,  'prop' => 'prop_bush',     'via' => [[-8.5, 0.5, 7.5], [-16.5, 0.5, 12.5]]],
            ['x' => -13.0, 'y' => 0.5,  'z' => 20.2,  'yaw' => 1.57, 'prop' => 'prop_chair',    'via' => [[-8.5, 0.5, 9.5], [-11.5, 0.5, 16.5]]],
            ['x' => -21.5, 'y' => 0.5,  'z' => 7.0,   'yaw' => 0.0,  'prop' => 'prop_lamp',     'via' => [[-9.5, 0.5, 5.5], [-17.5, 0.5, 6.5]]],
            // 东南糖果装卸仓库一楼
            ['x' => 20.5,  'y' => 0.5,  'z' => 18.5,  'yaw' => 0.0,  'prop' => 'prop_crate',    'via' => [[8.5, 0.5, 8.5], [15.0, 0.5, 16.5]]],
            ['x' => 12.8,  'y' => 0.5,  'z' => 20.2,  'yaw' => 1.57, 'prop' => 'prop_barrel',   'via' => [[8.5, 0.5, 9.5], [11.5, 0.5, 17.5]]],
            ['x' => 21.5,  'y' => 0.5,  'z' => 6.0,   'yaw' => 3.14, 'prop' => 'prop_crate',    'via' => [[9.5, 0.5, 5.5], [17.5, 0.5, 5.5]]],
            ['x' => 0.0,   'y' => 0.5,  'z' => -18.5, 'yaw' => 0.0,  'prop' => 'prop_mushroom', 'via' => [[5.5, 0.5, 0.0], [5.5, 0.5, -14.5], [2.0, 0.5, -18.5]]],
            // 西北烘焙坊二楼露天咖啡屋顶 (y = 3.02) & 东南仓库装卸二层 (y = 3.02)
            ['x' => -15.5, 'y' => 3.02, 'z' => -15.5, 'yaw' => 1.57, 'prop' => 'prop_chair',    'via' => [[-9.5, 0.5, 2.0], [-15.5, 0.5, -4.5], [-15.5, 1.76, -7.2], [-15.5, 3.02, -10.5]]],
            ['x' => 16.5,  'y' => 3.02, 'z' => 12.5,  'yaw' => -1.57,'prop' => 'prop_crate',    'via' => [[10.5, 0.5, 4.5], [16.5, 0.5, 4.2], [16.5, 1.76, 6.8], [16.5, 3.02, 9.5]]],
        ];
    }

    /**
     * 每张地图专属的 AI 猎人无障碍巡逻环网（覆盖所有地面区域与二层高台）
     */
    private static function seekerPatrolLoop(string $trackId): array
    {
        if ($trackId === 'space_base') {
            return [
                [0.0, 0.5, 21.0],
                [-10.5, 0.5, 17.5],
                [-18.5, 0.5, 18.0],
                [-16.0, 0.5, 7.5],
                [-11.5, 0.5, 3.2],
                [-11.5, 3.02, -4.0], // 西侧高空金属栈桥
                [-11.5, 0.5, 3.2],
                [-18.5, 0.5, -3.5],
                [-19.5, 0.5, -14.0],
                [-14.5, 0.5, -19.5],
                [-6.5, 0.5, -17.5],
                [6.5, 0.5, -17.5],
                [15.5, 0.5, -19.5],
                [19.5, 0.5, -12.0],
                [11.5, 0.5, 3.2],
                [11.5, 3.02, -4.0],  // 东侧高空金属栈桥
                [11.5, 0.5, 3.2],
                [18.5, 0.5, 9.0],
                [18.0, 0.5, 18.5],
                [9.5, 0.5, 16.5],
            ];
        }
        if ($trackId === 'magic_garden') {
            return [
                [0.0, 0.5, 21.0],
                [-10.5, 0.5, 18.0],
                [-18.5, 0.5, 18.0],
                [-15.5, 0.5, 8.5],
                [-20.5, 0.5, 2.0],
                [-15.5, 0.5, -7.8],
                [-18.5, 0.5, -17.5],
                [-12.0, 0.5, -19.5],
                [0.0, 0.5, -17.5],
                [12.5, 0.5, -19.5],
                [19.5, 0.5, -17.5],
                [17.5, 0.5, -7.5],
                [19.5, 0.5, 2.0],
                [7.2, 0.5, -2.5],
                [4.2, 3.02, -5.5],   // 登上中央古树二层树屋
                [7.2, 0.5, -2.5],
                [16.5, 0.5, 9.5],
                [18.5, 0.5, 18.0],
                [10.0, 0.5, 17.5],
                [0.0, 0.5, 11.0],
            ];
        }
        // candy_town 糖果小镇巡逻动线
        return [
            [0.0, 0.5, 21.0],
            [-11.0, 0.5, 18.0],
            [-19.5, 0.5, 15.5],
            [-19.5, 0.5, 6.5],
            [-15.5, 0.5, -4.5],
            [-15.5, 3.02, -14.5], // 登上西北甜品烘焙坊二楼露台
            [-15.5, 0.5, -4.5],
            [-21.0, 0.5, -15.5],
            [-10.0, 0.5, -20.5],
            [0.0, 0.5, -17.5],
            [13.0, 0.5, -18.5],
            [19.5, 0.5, -16.5],
            [19.5, 0.5, -8.5],
            [16.5, 0.5, 4.2],
            [16.5, 3.02, 12.0],   // 登上东南糖果装卸二层平台
            [16.5, 0.5, 4.2],
            [20.0, 0.5, 17.5],
            [11.5, 0.5, 19.0],
            [0.0, 0.5, 10.5],
        ];
    }

    public static function simulateHiderBot(
        string $trackId,
        string $botKey,
        int $slot,
        float $matchElapsedSec,
        int $avgPoints,
        int $matchSeed,
        ?array $seekerPose = null
    ): array {
        $spawn = self::spawnPosition('hider', $slot, $trackId);
        $spots = self::hidingSpots($trackId);
        $tierNorm = max(0.0, min(1.0, ($avgPoints - 950) / 1650.0));

        $baseIdx = abs(crc32($matchSeed . ':' . $trackId . ':spot_base')) % 14;
        $stepPrime = 3;
        $spotIdx = ($slot >= 3 && $tierNorm >= 0.45) ? (14 + ($slot % 2)) : (($baseIdx + $slot * $stepPrime) % 14);
        $spot = $spots[$spotIdx % count($spots)];

        $h1 = abs(crc32($matchSeed . ':' . $botKey . ':h'));
        $runSpeed = 7.8 + $tierNorm * 1.5 + (($h1 % 10) * 0.08);

        $waypoints = [[$spawn['x'], $spawn['y'], $spawn['z']]];
        foreach ($spot['via'] as $v) {
            $waypoints[] = [(float) $v[0], (float) $v[1], (float) $v[2]];
        }
        $waypoints[] = [(float) $spot['x'], (float) $spot['y'], (float) $spot['z']];

        $segLens = [];
        $totalLen = 0.0;
        for ($i = 0; $i < count($waypoints) - 1; $i++) {
            $a = $waypoints[$i];
            $b = $waypoints[$i + 1];
            $len = max(0.05, hypot($b[0] - $a[0], $b[2] - $a[2]));
            $segLens[] = $len;
            $totalLen += $len;
        }

        $startDelay = 0.25 + ($slot % 4) * 0.22;
        $travelT = max(0.0, $matchElapsedSec - $startDelay);
        $dist = $travelT * $runSpeed;

        if ($dist < $totalLen) {
            $acc = 0.0;
            $x = $spawn['x']; $y = $spawn['y']; $z = $spawn['z'];
            $vx = 0.0; $vz = 0.0; $yaw = 0.0;
            for ($i = 0; $i < count($segLens); $i++) {
                if ($dist <= $acc + $segLens[$i]) {
                    $u = ($dist - $acc) / $segLens[$i];
                    $a = $waypoints[$i];
                    $b = $waypoints[$i + 1];
                    $x = $a[0] + ($b[0] - $a[0]) * $u;
                    $y = $a[1] + ($b[1] - $a[1]) * $u;
                    $z = $a[2] + ($b[2] - $a[2]) * $u;
                    $dx = $b[0] - $a[0];
                    $dz = $b[2] - $a[2];
                    $l = max(0.01, hypot($dx, $dz));
                    $vx = ($dx / $l) * $runSpeed;
                    $vz = ($dz / $l) * $runSpeed;
                    $yaw = atan2(-$vx, -$vz);
                    break;
                }
                $acc += $segLens[$i];
            }
            $earlyDisguise = ($dist > $totalLen * 0.68) ? (string) $spot['prop'] : '';
            return [
                'x' => round($x, 2), 'y' => round($y, 2), 'z' => round($z, 2),
                'vx' => round($vx, 2), 'vz' => round($vz, 2), 'yaw' => round($yaw, 3),
                'anim' => 'walk', 'prop_type' => $earlyDisguise, 'disguised' => $earlyDisguise !== '', 'locked' => false,
            ];
        }

        $x = (float) $spot['x']; $y = (float) $spot['y']; $z = (float) $spot['z'];
        $yaw = (float) $spot['yaw']; $prop = (string) $spot['prop'];
        $locked = true; $anim = 'idle'; $vx = 0.0; $vz = 0.0;

        if ($matchElapsedSec > 16.5) {
            $seekT = $matchElapsedSec - 15.0;
            if ($tierNorm < 0.55) {
                $fidgetCycle = fmod($seekT + ($h1 % 19), 21.0);
                if ($fidgetCycle > 9.0 && $fidgetCycle < 9.9) {
                    $locked = false;
                    $yaw += sin($fidgetCycle * 10.0) * 0.45;
                    $x += sin($fidgetCycle * 8.0) * 0.22;
                    $anim = 'jump';
                }
            }
            if ($seekerPose !== null && $y < 1.0) {
                $sdx = $x - (float) ($seekerPose['x'] ?? 0.0);
                $sdz = $z - (float) ($seekerPose['z'] ?? 21.0);
                $sDist = hypot($sdx, $sdz);
                $panicRadius = $tierNorm >= 0.5 ? 2.4 : 3.7;
                if ($sDist < $panicRadius && $sDist > 0.05) {
                    $locked = false;
                    $nx = $sdx / $sDist; $nz = $sdz / $sDist;
                    $shift = min(1.3, ($panicRadius - $sDist) * 0.7);
                    $x = max(-22.5, min(22.5, $x + $nx * $shift));
                    $z = max(-22.5, min(22.5, $z + $nz * $shift));
                    $vx = $nx * 4.2; $vz = $nz * 4.2;
                    $yaw = atan2(-$vx, -$vz);
                    $anim = 'walk';
                }
            }
        }

        return [
            'x' => round($x, 2), 'y' => round($y, 2), 'z' => round($z, 2),
            'vx' => round($vx, 2), 'vz' => round($vz, 2), 'yaw' => round($yaw, 3),
            'anim' => $anim, 'prop_type' => $prop, 'disguised' => true, 'locked' => $locked,
        ];
    }

    public static function simulateSeekerBot(
        string $trackId,
        string $botKey,
        float $matchElapsedSec,
        int $avgPoints,
        int $matchSeed,
        array $aliveHiders
    ): array {
        $spawn = self::spawnPosition('seeker', 0, $trackId);
        if ($matchElapsedSec < 15.0) {
            return [
                'x' => $spawn['x'], 'y' => $spawn['y'], 'z' => $spawn['z'],
                'vx' => 0.0, 'vz' => 0.0, 'yaw' => 0.0, 'anim' => 'idle',
                'swing' => false, 'caught_key' => null, 'whiff_penalty' => false,
            ];
        }

        $tierNorm = max(0.0, min(1.0, ($avgPoints - 950) / 1650.0));
        $seekT = $matchElapsedSec - 15.0;
        $speed = 8.4 + $tierNorm * 2.1;

        $loop = self::seekerPatrolLoop($trackId);
        if ((abs(crc32($matchSeed . ':dir')) % 2) === 1) {
            $first = array_shift($loop);
            $loop = array_merge([$first], array_reverse($loop));
        }

        $hErr = abs(crc32($matchSeed . ':' . $botKey . ':serr'));
        $whiffWindow = (int) floor($seekT / 24.0);
        $whiffAt = 7.5 + (($hErr + $whiffWindow * 11) % 11);
        $inWhiffStun = ($tierNorm < 0.72) && (fmod($seekT, 24.0) >= $whiffAt && fmod($seekT, 24.0) < ($whiffAt + 1.5));

        $stunCount = ($tierNorm < 0.72) ? (int) floor(($seekT + (24.0 - $whiffAt)) / 24.0) : 0;
        $effectiveT = max(0.0, $seekT - max(0, $stunCount) * 1.4);
        if ($inWhiffStun) {
            $effectiveT = max(0.0, $effectiveT - (fmod($seekT, 24.0) - $whiffAt));
        }

        $segs = [];
        $loopLen = 0.0;
        $n = count($loop);
        for ($i = 0; $i < $n; $i++) {
            $a = $loop[$i];
            $b = $loop[($i + 1) % $n];
            $l = max(0.1, hypot($b[0] - $a[0], $b[2] - $a[2]));
            $segs[] = $l;
            $loopLen += $l;
        }

        $d = fmod($effectiveT * $speed, $loopLen);
        $acc = 0.0;
        $x = $loop[0][0]; $y = $loop[0][1]; $z = $loop[0][2];
        $vx = 0.0; $vz = 0.0; $yaw = 0.0;
        for ($i = 0; $i < $n; $i++) {
            if ($d <= $acc + $segs[$i]) {
                $u = ($d - $acc) / $segs[$i];
                $a = $loop[$i]; $b = $loop[($i + 1) % $n];
                $x = $a[0] + ($b[0] - $a[0]) * $u;
                $y = $a[1] + ($b[1] - $a[1]) * $u;
                $z = $a[2] + ($b[2] - $a[2]) * $u;
                if (!$inWhiffStun) {
                    $dx = $b[0] - $a[0]; $dz = $b[2] - $a[2];
                    $l = max(0.01, hypot($dx, $dz));
                    $vx = ($dx / $l) * $speed;
                    $vz = ($dz / $l) * $speed;
                    $yaw = atan2(-$vx, -$vz);
                }
                break;
            }
            $acc += $segs[$i];
        }

        $caughtKey = null;
        $swing = $inWhiffStun;
        if (!$inWhiffStun) {
            foreach ($aliveHiders as $h) {
                $hx = (float) ($h['x'] ?? 0.0);
                $hy = (float) ($h['y'] ?? 0.5);
                $hz = (float) ($h['z'] ?? 0.0);
                if (abs($hy - $y) > 2.2) continue;
                $dist = hypot($hx - $x, $hz - $z);
                $exposed = empty($h['disguised']) || empty($h['locked']);
                if ($exposed && $dist < 8.5 && $dist > 0.1) {
                    $pull = min(0.75, (8.5 - $dist) / 8.5);
                    $x += ($hx - $x) * $pull * 0.45;
                    $z += ($hz - $z) * $pull * 0.45;
                    $yaw = atan2(-($hx - $x), -($hz - $z));
                    $dist = hypot($hx - $x, $hz - $z);
                }
                $detectRadius = $exposed ? 3.2 : (2.7 + $tierNorm * 1.1);
                if ($dist <= $detectRadius) {
                    $bucket = (int) floor($seekT / 3.0);
                    $roll = abs(crc32($matchSeed . ':spot_chk:' . $h['player_key'] . ':' . $bucket)) % 100;
                    $spotChance = $exposed ? 96 : (int) round(30 + $tierNorm * 44);
                    if ($roll < $spotChance) {
                        $x = $hx - sin($yaw) * 0.9;
                        $z = $hz - cos($yaw) * 0.9;
                        $swing = true;
                        $caughtKey = (string) $h['player_key'];
                        break;
                    }
                }
            }
        }

        return [
            'x' => round($x, 2), 'y' => round($y, 2), 'z' => round($z, 2),
            'vx' => round($vx, 2), 'vz' => round($vz, 2), 'yaw' => round($yaw, 3),
            'anim' => $inWhiffStun ? 'idle' : ($swing ? 'jump' : 'walk'),
            'swing' => $swing, 'caught_key' => $caughtKey,
            'whiff_penalty' => $inWhiffStun && (fmod($seekT, 24.0) - $whiffAt) < 0.12,
        ];
    }

    // =========================================================================
    // 公共基础配置与免跳阶梯生成器
    // =========================================================================
    private static function baseConfig(string $sky, string $trackId, float $fog = 0.0042, string $amb = '#eef6ff', float $ambI = 0.95, float $sunI = 1.2): array
    {
        return [
            'version' => 5,
            'mode' => '3d',
            'isPropHunt' => true,
            'trackId' => $trackId,
            'propPalette' => self::propPalette($trackId),
            'propLabels' => self::propLabels($trackId),
            'multiplayer' => ['enabled' => true, 'enableChat' => false, 'maxPlayers' => 5],
            'world' => [
                'skyColor' => $sky,
                'fogColor' => $sky,
                'fogDensity' => $fog,
                'ambientColor' => $amb,
                'ambientIntensity' => $ambI,
                'sunColor' => '#fff9ed',
                'sunIntensity' => $sunI,
                'gravity' => -24,
                'fallResetY' => -8,
            ],
            'camera' => [
                'mode' => 'third_person',
                'allowSwitch' => true,
                'distance' => 8.6,
                'height' => 4.2,
                'fov' => 62,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 8.9,
                'jumpForce' => 11.4,
                'rollBoost' => 15.2,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'triggers' => [],
            'script' => '',
        ];
    }

    /**
     * 生成通用封闭外围地板与四周围墙（具体地形、建筑与二层结构完全由三张地图各自独立雕刻）
     */
    private static function outerBoundary(string $floorColor, string $wallColor, string $trimColor, string $hunterPadColor, float $hiderZ = 5.5): array
    {
        return [
            ['id' => 'main_floor', 'name' => '广场地板', 'type' => 'box', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [50, 1.0, 50], 'color' => $floorColor, 'collider' => true],
            ['id' => 'spawn_hiders', 'name' => '躲藏者广场', 'type' => 'spawn', 'position' => [0, 0.506, $hiderZ], 'rotation' => [0, 0, 0], 'scale' => [9.4, 0.012, 3.8], 'color' => '#ffffff', 'collider' => false],
            ['id' => 'hunter_pad', 'name' => '猎人出发台', 'type' => 'box', 'position' => [0, 0.506, 21.0], 'rotation' => [0, 0, 0], 'scale' => [6.6, 0.014, 4.4], 'color' => $hunterPadColor, 'collider' => false],
            // 封闭外墙 + 顶部压顶线脚
            ['id' => 'wall_n', 'name' => '北围墙', 'type' => 'box', 'position' => [0, 2.7, -25.2], 'rotation' => [0, 0, 0], 'scale' => [51.4, 4.6, 1.2], 'color' => $wallColor, 'collider' => true],
            ['id' => 'wall_s', 'name' => '南围墙', 'type' => 'box', 'position' => [0, 2.7, 25.2], 'rotation' => [0, 0, 0], 'scale' => [51.4, 4.6, 1.2], 'color' => $wallColor, 'collider' => true],
            ['id' => 'wall_w', 'name' => '西围墙', 'type' => 'box', 'position' => [-25.2, 2.7, 0], 'rotation' => [0, 0, 0], 'scale' => [1.2, 4.6, 51.4], 'color' => $wallColor, 'collider' => true],
            ['id' => 'wall_e', 'name' => '东围墙', 'type' => 'box', 'position' => [25.2, 2.7, 0], 'rotation' => [0, 0, 0], 'scale' => [1.2, 4.6, 51.4], 'color' => $wallColor, 'collider' => true],
            ['id' => 'trim_n', 'name' => '北墙檐', 'type' => 'box', 'position' => [0, 5.15, -25.2], 'rotation' => [0, 0, 0], 'scale' => [51.8, 0.36, 1.5], 'color' => $trimColor, 'collider' => false],
            ['id' => 'trim_s', 'name' => '南墙檐', 'type' => 'box', 'position' => [0, 5.15, 25.2], 'rotation' => [0, 0, 0], 'scale' => [51.8, 0.36, 1.5], 'color' => $trimColor, 'collider' => false],
            ['id' => 'trim_w', 'name' => '西墙檐', 'type' => 'box', 'position' => [-25.2, 5.15, 0], 'rotation' => [0, 0, 0], 'scale' => [1.5, 0.36, 51.8], 'color' => $trimColor, 'collider' => false],
            ['id' => 'trim_e', 'name' => '东墙檐', 'type' => 'box', 'position' => [25.2, 5.15, 0], 'rotation' => [0, 0, 0], 'scale' => [1.5, 0.36, 51.8], 'color' => $trimColor, 'collider' => false],
        ];
    }

    /**
     * 免跳直走 6 级顺滑楼梯（从 y=0.5 抬升至 y=3.02；dir: 'n'/-z, 's'/+z, 'w'/-x, 'e'/+x）
     */
    private static function buildStaircase(string $prefix, float $startX, float $startZ, string $dir, float $width, string $color): array
    {
        $steps = [];
        for ($s = 1; $s <= 6; $s++) {
            $topY = 0.5 + $s * 0.36;
            $h = $topY - 0.5;
            $cy = 0.5 + $h * 0.5;
            $off = ($s - 0.5) * 0.72;
            $cx = $startX; $cz = $startZ;
            $sx = $width; $sz = 0.78;
            if ($dir === 'n') {
                $cz = $startZ - $off;
            } elseif ($dir === 's') {
                $cz = $startZ + $off;
            } elseif ($dir === 'w') {
                $cx = $startX - $off; $sx = 0.78; $sz = $width;
            } else {
                $cx = $startX + $off; $sx = 0.78; $sz = $width;
            }
            $steps[] = [
                'id' => $prefix . '_' . $s,
                'name' => '阶梯' . $s,
                'type' => 'box',
                'position' => [round($cx, 3), round($cy, 3), round($cz, 3)],
                'rotation' => [0, 0, 0],
                'scale' => [round($sx, 3), round($h, 3), round($sz, 3)],
                'color' => $color,
                'collider' => true,
            ];
        }
        return $steps;
    }

    // =========================================================================
    // 地图 1：糖果小镇 (candy_town) — 蛋糕钟塔喷泉 + 可进双层烘焙坊 + 棒棒糖咖啡街 + 甜甜圈公园 + 双层糖果仓
    // =========================================================================
    private static function candyTown(): array
    {
        $pal = self::propPalette('candy_town');
        $scene = self::baseConfig('#ffeef6', 'candy_town', 0.0038, '#fff2f7', 0.96, 1.22);
        $objs = self::outerBoundary('#fff7fa', '#f3a8c4', '#ffffff', '#ec5b86', 5.5);

        // 十字马卡龙糖霜步道贴花（零碰撞，增强街区辨识度）
        $decorAndArch = [
            ['id' => 'ct_road_ns', 'name' => '糖果大道', 'type' => 'box', 'position' => [0, 0.522, 0], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.014, 46], 'color' => '#ffe0ec', 'collider' => false],
            ['id' => 'ct_road_ew', 'name' => '烘焙横街', 'type' => 'box', 'position' => [0, 0.514, 1.5], 'rotation' => [0, 0, 0], 'scale' => [46, 0.014, 5.2], 'color' => '#ffe0ec', 'collider' => false],
            ['id' => 'ct_plaza_ring', 'name' => '中心圆环砖', 'type' => 'cylinder', 'position' => [0, 0.532, -4.5], 'rotation' => [0, 0, 0], 'scale' => [11.0, 0.014, 11.0], 'color' => '#fff0c2', 'collider' => false],

            // 1. 中央三层草莓蛋糕钟塔喷泉 (0, -4.5)
            ['id' => 'ct_pool', 'name' => '奶油水池', 'type' => 'cylinder', 'position' => [0, 0.95, -4.5], 'rotation' => [0, 0, 0], 'scale' => [6.4, 0.9, 6.4], 'color' => '#7fd3f7', 'collider' => true],
            ['id' => 'ct_cake_1', 'name' => '蛋糕底层', 'type' => 'cylinder', 'position' => [0, 1.85, -4.5], 'rotation' => [0, 0, 0], 'scale' => [4.2, 1.1, 4.2], 'color' => '#ff9ebb', 'collider' => true],
            ['id' => 'ct_cake_2', 'name' => '蛋糕二层', 'type' => 'cylinder', 'position' => [0, 2.95, -4.5], 'rotation' => [0, 0, 0], 'scale' => [2.6, 1.1, 2.6], 'color' => '#ffffff', 'collider' => true],
            ['id' => 'ct_cake_top', 'name' => '黄金糖果顶', 'type' => 'sphere', 'position' => [0, 4.05, -4.5], 'rotation' => [0, 0, 0], 'scale' => [1.5, 1.5, 1.5], 'color' => '#f5b301', 'collider' => false],

            // 2. 西北·双层可进甜品烘焙坊 (x ∈ [-19.5, -11.5], z ∈ [-19.5, -10.5])：一楼可绕行藏匿 + 屋顶露天咖啡座 (y=3.02)
            ['id' => 'ct_bake_roof', 'name' => '烘焙坊二楼露台', 'type' => 'box', 'position' => [-15.5, 2.74, -15.0], 'rotation' => [0, 0, 0], 'scale' => [8.4, 0.56, 9.2], 'color' => '#ffd6e6', 'collider' => true],
            ['id' => 'ct_bake_wall_w', 'name' => '烘焙坊西墙', 'type' => 'box', 'position' => [-19.3, 1.6, -15.0], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.2, 8.6], 'color' => '#ffbfd4', 'collider' => true],
            ['id' => 'ct_bake_wall_e1', 'name' => '烘焙坊东柱北', 'type' => 'box', 'position' => [-11.7, 1.6, -18.2], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.2, 2.2], 'color' => '#ffbfd4', 'collider' => true],
            ['id' => 'ct_bake_wall_e2', 'name' => '烘焙坊东柱南', 'type' => 'box', 'position' => [-11.7, 1.6, -11.8], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.2, 2.2], 'color' => '#ffbfd4', 'collider' => true],
            ['id' => 'ct_bake_counter', 'name' => '马卡龙柜台', 'type' => 'box', 'position' => [-17.4, 1.05, -14.2], 'rotation' => [0, 0, 0], 'scale' => [1.4, 1.1, 3.6], 'color' => '#f5b301', 'collider' => true],
            ['id' => 'ct_bake_umb', 'name' => '屋顶遮阳伞', 'type' => 'decor_umbrella', 'position' => [-17.4, 3.02, -16.8], 'rotation' => [0, 0, 0], 'scale' => [1.1, 1.1, 1.1], 'color' => '#ec5b86', 'collider' => false],
            ['id' => 'ct_bake_sign', 'name' => '屋顶奶油牌坊', 'type' => 'box', 'position' => [-15.5, 4.3, -19.2], 'rotation' => [0, 0, 0], 'scale' => [6.6, 1.0, 0.5], 'color' => '#ec5b86', 'collider' => false],

            // 3. 东北·棒棒糖甜点咖啡街 (巨型棒棒糖地标 + 双色遮阳茶座)
            ['id' => 'ct_lolli_1', 'name' => '草莓棒棒糖', 'type' => 'decor_lollipop', 'position' => [10.0, 0.5, -18.0], 'rotation' => [0, 0.4, 0], 'scale' => [1.1, 1.1, 1.1], 'color' => '#ff5c8a', 'collider' => false],
            ['id' => 'ct_lolli_2', 'name' => '薄荷棒棒糖', 'type' => 'decor_lollipop', 'position' => [22.8, 0.5, -15.5], 'rotation' => [0, -0.5, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#2eb872', 'collider' => false],
            ['id' => 'ct_cafe_wall', 'name' => '咖啡街隔屏', 'type' => 'box', 'position' => [15.0, 1.7, -14.8], 'rotation' => [0, 0, 0], 'scale' => [5.6, 2.4, 0.9], 'color' => '#b9e3ff', 'collider' => true],
            ['id' => 'ct_cafe_umb1', 'name' => '咖啡阳伞1', 'type' => 'decor_umbrella', 'position' => [17.2, 0.5, -19.5], 'rotation' => [0, 0, 0], 'scale' => [1.05, 1.05, 1.05], 'color' => '#2b86e6', 'collider' => false],
            ['id' => 'ct_cafe_umb2', 'name' => '咖啡阳伞2', 'type' => 'decor_umbrella', 'position' => [17.5, 0.5, -9.8], 'rotation' => [0, 0, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#f5b301', 'collider' => false],
            ['id' => 'ct_arch_n', 'name' => '北街糖果拱门', 'type' => 'decor_arch', 'position' => [0, 0.5, -14.5], 'rotation' => [0, 0, 0], 'scale' => [1.1, 1.1, 1.1], 'color' => '#ec5b86', 'collider' => false],

            // 4. 西南·甜甜圈公园 + 布丁弹跳垫
            ['id' => 'ct_donut_1', 'name' => '巨型甜甜圈门', 'type' => 'decor_donut', 'position' => [-15.5, 0.5, 13.5], 'rotation' => [0, 0.5, 0], 'scale' => [1.15, 1.15, 1.15], 'color' => '#ff8fb1', 'collider' => false],
            ['id' => 'ct_park_wall', 'name' => '公园糖霜矮墙', 'type' => 'box', 'position' => [-12.2, 1.5, 11.5], 'rotation' => [0, 0, 0], 'scale' => [0.9, 2.0, 5.2], 'color' => '#ffd6a5', 'collider' => true],
            ['id' => 'ct_lolli_3', 'name' => '柠檬棒棒糖', 'type' => 'decor_lollipop', 'position' => [-22.6, 0.5, 11.5], 'rotation' => [0, 0.8, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#f5b301', 'collider' => false],
            ['id' => 'ct_jump_w', 'name' => '布丁弹跳垫', 'type' => 'bounce', 'position' => [-19.8, 0.68, -6.5], 'rotation' => [0, 0, 0], 'scale' => [2.3, 0.36, 2.3], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 14.5]],

            // 5. 东南·糖果装卸仓库（二层露台 y=3.02 + 一楼遮蔽柱）
            ['id' => 'ct_wh_deck', 'name' => '仓库二层平台', 'type' => 'box', 'position' => [16.5, 2.74, 13.2], 'rotation' => [0, 0, 0], 'scale' => [8.2, 0.56, 7.2], 'color' => '#d8c7ff', 'collider' => true],
            ['id' => 'ct_wh_pil1', 'name' => '仓库柱1', 'type' => 'cylinder', 'position' => [13.0, 1.55, 16.0], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.1, 0.7], 'color' => '#8f72d9', 'collider' => true],
            ['id' => 'ct_wh_pil2', 'name' => '仓库柱2', 'type' => 'cylinder', 'position' => [20.0, 1.55, 16.0], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.1, 0.7], 'color' => '#8f72d9', 'collider' => true],
            ['id' => 'ct_wh_wall', 'name' => '仓库货隔板', 'type' => 'box', 'position' => [12.5, 1.6, 12.2], 'rotation' => [0, 0, 0], 'scale' => [0.8, 2.2, 4.6], 'color' => '#c7b2fc', 'collider' => true],
            ['id' => 'ct_jump_e', 'name' => '仓库弹跳垫', 'type' => 'bounce', 'position' => [11.2, 0.68, 16.5], 'rotation' => [0, 0, 0], 'scale' => [2.3, 0.36, 2.3], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 14.5]],
        ];

        // 两条免跳直走阶梯：西北烘焙坊南侧上屋顶 (z: -5.8 -> -10.4)，东南仓库北侧上二楼 (z: 5.0 -> 9.6)
        $stairs = array_merge(
            self::buildStaircase('ct_st_nw', -15.5, -5.8, 'n', 3.6, '#ec5b86'),
            self::buildStaircase('ct_st_se', 16.5, 5.0, 's', 3.6, '#846bc9')
        );

        // 46 个精排场景道具（遍布广场、烘焙坊室内/屋顶、咖啡街、公园与仓库）
        $props = [
            // 西北烘焙坊室内与周边
            ['prop_crate', -13.6, 0.5, -17.6], ['prop_crate', -17.8, 0.5, -18.0], ['prop_barrel', -22.4, 0.5, -18.5],
            ['prop_barrel', -22.8, 0.5, -13.5], ['prop_crate', -22.5, 0.5, -22.8], ['prop_lamp', -12.6, 0.5, -22.5],
            ['prop_bush', -8.0, 0.5, -22.4], ['prop_mushroom', -6.2, 0.5, -15.5], ['prop_crate', -22.5, 0.5, -9.2],
            // 西北烘焙坊二楼屋顶 (y = 3.02)
            ['prop_chair', -13.2, 3.02, -17.2], ['prop_chair', -17.5, 3.02, -13.2], ['prop_mushroom', -13.2, 3.02, -13.2], ['prop_lamp', -18.2, 3.02, -18.0],
            // 东北咖啡街区
            ['prop_chair', 11.4, 0.5, -21.2], ['prop_chair', 15.8, 0.5, -21.2], ['prop_mushroom', 18.8, 0.5, -21.4],
            ['prop_crate', 22.8, 0.5, -21.8], ['prop_bush', 22.8, 0.5, -11.8], ['prop_bush', 22.8, 0.5, -7.0],
            ['prop_barrel', 16.4, 0.5, -10.8], ['prop_lamp', 8.8, 0.5, -12.5], ['prop_chair', 19.2, 0.5, -12.2],
            ['prop_mushroom', 2.4, 0.5, -21.2], ['prop_bush', -2.8, 0.5, -21.2],
            // 中央广场边缘
            ['prop_lamp', -6.8, 0.5, -4.5], ['prop_lamp', 6.8, 0.5, -4.5], ['prop_bush', -6.5, 0.5, 1.0], ['prop_bush', 6.5, 0.5, 1.0],
            // 西南甜甜圈公园
            ['prop_bush', -22.6, 0.5, 18.8], ['prop_bush', -22.6, 0.5, 14.5], ['prop_chair', -15.6, 0.5, 21.8],
            ['prop_chair', -10.4, 0.5, 21.8], ['prop_lamp', -22.8, 0.5, 9.2], ['prop_mushroom', -18.0, 0.5, 19.5],
            ['prop_barrel', -9.2, 0.5, 15.8], ['prop_crate', -22.5, 0.5, 22.2],
            // 东南糖果仓库一楼与二楼
            ['prop_crate', 22.6, 0.5, 21.0], ['prop_crate', 18.2, 0.5, 21.6], ['prop_barrel', 15.0, 0.5, 22.0],
            ['prop_barrel', 10.2, 0.5, 21.5], ['prop_crate', 22.8, 0.5, 8.2], ['prop_crate', 22.8, 0.5, 12.8],
            ['prop_lamp', 9.2, 0.5, 9.2], ['prop_mushroom', 16.5, 0.5, 15.8],
            // 东南仓库二层露台 (y = 3.02)
            ['prop_crate', 18.8, 3.02, 14.8], ['prop_barrel', 14.2, 3.02, 14.8], ['prop_lamp', 19.2, 3.02, 10.6],
        ];

        foreach ($decorAndArch as $a) $objs[] = $a;
        foreach ($stairs as $st) $objs[] = $st;
        foreach ($props as $idx => $p) {
            $type = $p[0];
            $objs[] = [
                'id' => 'ct_p_' . $idx,
                'name' => self::propLabels('candy_town')[$type] ?? $type,
                'type' => $type,
                'position' => [$p[1], $p[2], $p[3]],
                'rotation' => [0, ($idx % 4) * 1.57, 0],
                'scale' => [1, 1, 1],
                'color' => $pal[$type] ?? '#f08a24',
                'collider' => true,
            ];
        }

        $scene['objects'] = $objs;
        return $scene;
    }

    // =========================================================================
    // 地图 2：星际基地 (space_base) — 发光反应堆塔 + 双翼金属天桥 + 舰桥指挥厅 + 休眠舱 + 集装箱迷宫
    // =========================================================================
    private static function spaceBase(): array
    {
        $pal = self::propPalette('space_base');
        $scene = self::baseConfig('#1c2d4a', 'space_base', 0.0046, '#b8d8ff', 0.92, 1.15);
        $objs = self::outerBoundary('#2d3e57', '#425877', '#38bdf8', '#0284c7', 5.5);

        $decorAndArch = [
            // 荧光导航地板条（零碰撞）
            ['id' => 'sb_strip_1', 'name' => '主航道光带', 'type' => 'box', 'position' => [0, 0.526, 2.0], 'rotation' => [0, 0, 0], 'scale' => [3.2, 0.014, 42], 'color' => '#38bdf8', 'collider' => false],
            ['id' => 'sb_strip_2', 'name' => '东西光带', 'type' => 'box', 'position' => [0, 0.518, 5.5], 'rotation' => [0, 0, 0], 'scale' => [44, 0.014, 2.4], 'color' => '#38bdf8', 'collider' => false],
            ['id' => 'sb_pad_ring', 'name' => '东南停机坪标线', 'type' => 'cylinder', 'position' => [16.0, 0.516, 17.5], 'rotation' => [0, 0, 0], 'scale' => [8.2, 0.016, 8.2], 'color' => '#0ea5e9', 'collider' => false],
            ['id' => 'sb_bio_floor', 'name' => '西南温室地台', 'type' => 'box', 'position' => [-16.0, 0.516, 17.5], 'rotation' => [0, 0, 0], 'scale' => [11.0, 0.016, 9.0], 'color' => '#14532d', 'collider' => false],

            // 1. 中央等离子反应堆核心塔 + 悬空全息能量环
            ['id' => 'sb_core_base', 'name' => '反应堆底座', 'type' => 'cylinder', 'position' => [0, 1.35, -4.0], 'rotation' => [0, 0, 0], 'scale' => [5.0, 1.7, 5.0], 'color' => '#334155', 'collider' => true],
            ['id' => 'sb_core_tube', 'name' => '反应堆光柱', 'type' => 'cylinder', 'position' => [0, 3.8, -4.0], 'rotation' => [0, 0, 0], 'scale' => [2.2, 3.6, 2.2], 'color' => '#38bdf8', 'collider' => true],
            ['id' => 'sb_holo_main', 'name' => '中央全息星环', 'type' => 'decor_holo', 'position' => [0, 4.4, -4.0], 'rotation' => [0, 0, 0], 'scale' => [1.5, 1.5, 1.5], 'color' => '#38bdf8', 'collider' => false],

            // 2. 东西双翼高空金属栈桥 (y = 3.02，连通两侧高地，桥下通透可跑!)
            ['id' => 'sb_deck_w', 'name' => '西翼金属栈桥', 'type' => 'box', 'position' => [-11.5, 2.74, -4.0], 'rotation' => [0, 0, 0], 'scale' => [5.4, 0.56, 7.4], 'color' => '#64748b', 'collider' => true],
            ['id' => 'sb_deck_e', 'name' => '东翼金属栈桥', 'type' => 'box', 'position' => [11.5, 2.74, -4.0], 'rotation' => [0, 0, 0], 'scale' => [5.4, 0.56, 7.4], 'color' => '#64748b', 'collider' => true],
            ['id' => 'sb_bridge_mid', 'name' => '中央高空横桥', 'type' => 'box', 'position' => [0, 2.74, -9.2], 'rotation' => [0, 0, 0], 'scale' => [22.0, 0.48, 2.6], 'color' => '#475569', 'collider' => true],
            ['id' => 'sb_pil_w1', 'name' => '西桥支柱1', 'type' => 'cylinder', 'position' => [-13.6, 1.55, -7.0], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.1, 0.7], 'color' => '#38bdf8', 'collider' => true],
            ['id' => 'sb_pil_e1', 'name' => '东桥支柱1', 'type' => 'cylinder', 'position' => [13.6, 1.55, -7.0], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.1, 0.7], 'color' => '#38bdf8', 'collider' => true],

            // 3. 北侧·舰桥指挥大厅（双门洞结构 + 蓝光主控屏）
            ['id' => 'sb_cmd_wall_l', 'name' => '指挥厅前左壁', 'type' => 'box', 'position' => [-6.0, 1.9, -14.2], 'rotation' => [0, 0, 0], 'scale' => [6.5, 2.8, 0.9], 'color' => '#475569', 'collider' => true],
            ['id' => 'sb_cmd_wall_r', 'name' => '指挥厅前右壁', 'type' => 'box', 'position' => [6.0, 1.9, -14.2], 'rotation' => [0, 0, 0], 'scale' => [6.5, 2.8, 0.9], 'color' => '#475569', 'collider' => true],
            ['id' => 'sb_cmd_screen', 'name' => '星图主控屏', 'type' => 'box', 'position' => [0, 2.3, -22.2], 'rotation' => [0, 0, 0], 'scale' => [9.5, 2.6, 0.8], 'color' => '#0284c7', 'collider' => true],
            ['id' => 'sb_cmd_desk', 'name' => '中央指挥桌', 'type' => 'box', 'position' => [0, 1.05, -18.5], 'rotation' => [0, 0, 0], 'scale' => [5.4, 1.1, 1.8], 'color' => '#334155', 'collider' => true],
            ['id' => 'sb_holo_cmd', 'name' => '星图投影球', 'type' => 'decor_holo', 'position' => [0, 2.4, -18.5], 'rotation' => [0, 0, 0], 'scale' => [0.75, 0.75, 0.75], 'color' => '#38bdf8', 'collider' => false],

            // 4. 西侧·低温休眠反应舱阵
            ['id' => 'sb_pod_1', 'name' => '休眠能量釜A', 'type' => 'cylinder', 'position' => [-18.2, 2.1, -8.5], 'rotation' => [0, 0, 0], 'scale' => [2.6, 3.2, 2.6], 'color' => '#0ea5e9', 'collider' => true],
            ['id' => 'sb_pod_2', 'name' => '休眠能量釜B', 'type' => 'cylinder', 'position' => [-18.2, 2.1, 2.5], 'rotation' => [0, 0, 0], 'scale' => [2.6, 3.2, 2.6], 'color' => '#0ea5e9', 'collider' => true],
            ['id' => 'sb_wall_sw', 'name' => '温室隔离墙', 'type' => 'box', 'position' => [-12.2, 1.7, 13.0], 'rotation' => [0, 0, 0], 'scale' => [6.2, 2.4, 0.9], 'color' => '#334155', 'collider' => true],
            ['id' => 'sb_jump_w', 'name' => '重力推进垫W', 'type' => 'bounce', 'position' => [-11.5, 0.68, -11.5], 'rotation' => [0, 0, 0], 'scale' => [2.3, 0.36, 2.3], 'color' => '#10b981', 'collider' => true, 'props' => ['power' => 14.5]],

            // 5. 东侧·星际货运集装箱迷宫
            ['id' => 'sb_cont_1', 'name' => '蓝星集装箱', 'type' => 'box', 'position' => [18.0, 1.85, -7.8], 'rotation' => [0, 0, 0], 'scale' => [3.4, 2.7, 6.2], 'color' => '#1d4ed8', 'collider' => true],
            ['id' => 'sb_cont_2', 'name' => '琥珀集装箱', 'type' => 'box', 'position' => [18.0, 1.85, 2.8], 'rotation' => [0, 0, 0], 'scale' => [3.4, 2.7, 5.8], 'color' => '#d97706', 'collider' => true],
            ['id' => 'sb_wall_se', 'name' => '机库挡风板', 'type' => 'box', 'position' => [12.2, 1.7, 13.0], 'rotation' => [0, 0, 0], 'scale' => [6.2, 2.4, 0.9], 'color' => '#334155', 'collider' => true],
            ['id' => 'sb_jump_e', 'name' => '重力推进垫E', 'type' => 'bounce', 'position' => [11.5, 0.68, -11.5], 'rotation' => [0, 0, 0], 'scale' => [2.3, 0.36, 2.3], 'color' => '#10b981', 'collider' => true, 'props' => ['power' => 14.5]],
        ];

        $stairs = array_merge(
            self::buildStaircase('sb_st_w', -11.5, 3.8, 'n', 3.4, '#38bdf8'),
            self::buildStaircase('sb_st_e', 11.5, 3.8, 'n', 3.4, '#38bdf8')
        );

        $props = [
            // 舰桥指挥厅与北翼
            ['prop_chair', -3.6, 0.5, -20.0], ['prop_chair', 3.6, 0.5, -20.0], ['prop_lamp', -9.2, 0.5, -21.2], ['prop_lamp', 9.2, 0.5, -21.2],
            ['prop_crate', -19.2, 0.5, -21.5], ['prop_crate', -14.0, 0.5, -22.0], ['prop_barrel', -22.4, 0.5, -18.0], ['prop_mushroom', -12.0, 0.5, -17.0],
            ['prop_barrel', 19.2, 0.5, -21.5], ['prop_crate', 14.0, 0.5, -22.0], ['prop_crate', 22.4, 0.5, -18.0], ['prop_mushroom', 12.0, 0.5, -17.0],
            // 西侧休眠能源舱
            ['prop_barrel', -22.8, 0.5, -10.5], ['prop_barrel', -22.8, 0.5, -6.5], ['prop_lamp', -22.8, 0.5, -0.5],
            ['prop_crate', -22.8, 0.5, 5.2], ['prop_barrel', -22.5, 0.5, 10.8], ['prop_chair', -15.5, 0.5, -3.5],
            ['prop_mushroom', -15.5, 0.5, 7.8], ['prop_lamp', -6.8, 0.5, -4.0],
            // 东侧集装箱迷宫
            ['prop_crate', 22.8, 0.5, -10.5], ['prop_crate', 22.8, 0.5, -5.5], ['prop_barrel', 22.8, 0.5, 1.2],
            ['prop_crate', 22.8, 0.5, 5.8], ['prop_lamp', 22.5, 0.5, 11.2], ['prop_barrel', 14.8, 0.5, -1.8],
            ['prop_crate', 15.0, 0.5, 7.6], ['prop_lamp', 6.8, 0.5, -4.0],
            // 西南生态培养穹顶（绿植/蘑菇/座椅丰富）
            ['prop_bush', -22.2, 0.5, 18.0], ['prop_bush', -22.2, 0.5, 22.0], ['prop_bush', -16.8, 0.5, 21.8],
            ['prop_mushroom', -15.2, 0.5, 17.5], ['prop_mushroom', -10.0, 0.5, 21.8], ['prop_lamp', -9.2, 0.5, 15.5], ['prop_chair', -18.2, 0.5, 15.2],
            // 东南着陆坪补给区
            ['prop_crate', 22.2, 0.5, 18.0], ['prop_crate', 22.2, 0.5, 22.0], ['prop_barrel', 16.8, 0.5, 21.8],
            ['prop_barrel', 10.0, 0.5, 21.8], ['prop_crate', 16.2, 0.5, 15.8], ['prop_lamp', 9.2, 0.5, 15.5], ['prop_mushroom', 21.5, 0.5, 15.0],
            // 双翼金属栈桥二层 (y = 3.02)
            ['prop_crate', -13.2, 3.02, -5.8], ['prop_barrel', -9.8, 3.02, -6.0], ['prop_lamp', 9.8, 3.02, -6.0], ['prop_crate', 13.2, 3.02, -5.8],
        ];

        foreach ($decorAndArch as $a) $objs[] = $a;
        foreach ($stairs as $st) $objs[] = $st;
        foreach ($props as $idx => $p) {
            $type = $p[0];
            $objs[] = [
                'id' => 'sb_p_' . $idx,
                'name' => self::propLabels('space_base')[$type] ?? $type,
                'type' => $type,
                'position' => [$p[1], $p[2], $p[3]],
                'rotation' => [0, ($idx % 4) * 1.57, 0],
                'scale' => [1, 1, 1],
                'color' => $pal[$type] ?? '#3b82f6',
                'collider' => true,
            ];
        }

        $scene['objects'] = $objs;
        return $scene;
    }

    // =========================================================================
    // 地图 3：奇幻花园 (magic_garden) — 千年荧光古树树屋 + 玫瑰石柱花廊 + 树篱迷宫 + 荧光巨菇溪流林
    // =========================================================================
    private static function magicGarden(): array
    {
        $pal = self::propPalette('magic_garden');
        $scene = self::baseConfig('#daf6e6', 'magic_garden', 0.0038, '#f0fff4', 0.96, 1.24);
        $objs = self::outerBoundary('#e6f6e8', '#467d57', '#d8c39e', '#1f8a58', 6.5);

        $decorAndArch = [
            // 石板园径与东侧萤火浅溪（零碰撞，可自由涉水奔跑）
            ['id' => 'mg_path_ns', 'name' => '碎石花径', 'type' => 'box', 'position' => [0, 0.516, 2.0], 'rotation' => [0, 0, 0], 'scale' => [4.8, 0.014, 44], 'color' => '#efe5d0', 'collider' => false],
            ['id' => 'mg_stream', 'name' => '精灵浅溪', 'type' => 'box', 'position' => [15.5, 0.524, 0.5], 'rotation' => [0, 0, 0], 'scale' => [5.2, 0.014, 24.0], 'color' => '#7dd3fc', 'collider' => false],
            ['id' => 'mg_bridge', 'name' => '白石拱桥面', 'type' => 'box', 'position' => [15.5, 0.58, 3.5], 'rotation' => [0, 0, 0], 'scale' => [6.8, 0.12, 3.4], 'color' => '#f5efe2', 'collider' => false],

            // 1. 中央·千年荧光古树与环树二层木屋露台 (y = 3.02)
            ['id' => 'mg_trunk', 'name' => '世界古树干', 'type' => 'cylinder', 'position' => [0, 3.2, -3.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 5.4, 3.2], 'color' => '#7a5230', 'collider' => true],
            ['id' => 'mg_crown_1', 'name' => '古树主冠', 'type' => 'sphere', 'position' => [0, 6.6, -3.5], 'rotation' => [0, 0, 0], 'scale' => [9.6, 4.2, 9.6], 'color' => '#27ae60', 'collider' => false],
            ['id' => 'mg_crown_2', 'name' => '古树侧冠L', 'type' => 'sphere', 'position' => [-3.6, 5.8, -5.0], 'rotation' => [0, 0, 0], 'scale' => [5.2, 3.0, 5.2], 'color' => '#2ecc71', 'collider' => false],
            ['id' => 'mg_crown_3', 'name' => '古树侧冠R', 'type' => 'sphere', 'position' => [3.6, 5.8, -2.0], 'rotation' => [0, 0, 0], 'scale' => [5.2, 3.0, 5.2], 'color' => '#229954', 'collider' => false],
            ['id' => 'mg_tree_deck', 'name' => '古树二层树屋台', 'type' => 'box', 'position' => [0, 2.74, -3.5], 'rotation' => [0, 0, 0], 'scale' => [11.2, 0.56, 7.6], 'color' => '#b07b48', 'collider' => true],
            ['id' => 'mg_td_pil1', 'name' => '树屋木柱1', 'type' => 'cylinder', 'position' => [-4.8, 1.55, -6.6], 'rotation' => [0, 0, 0], 'scale' => [0.65, 2.1, 0.65], 'color' => '#7a5230', 'collider' => true],
            ['id' => 'mg_td_pil2', 'name' => '树屋木柱2', 'type' => 'cylinder', 'position' => [4.8, 1.55, -6.6], 'rotation' => [0, 0, 0], 'scale' => [0.65, 2.1, 0.65], 'color' => '#7a5230', 'collider' => true],
            ['id' => 'mg_td_pil3', 'name' => '树屋木柱3', 'type' => 'cylinder', 'position' => [-4.8, 1.55, -0.4], 'rotation' => [0, 0, 0], 'scale' => [0.65, 2.1, 0.65], 'color' => '#7a5230', 'collider' => true],
            ['id' => 'mg_td_pil4', 'name' => '树屋木柱4', 'type' => 'cylinder', 'position' => [4.8, 1.55, -0.4], 'rotation' => [0, 0, 0], 'scale' => [0.65, 2.1, 0.65], 'color' => '#7a5230', 'collider' => true],

            // 2. 北侧·古典玫瑰石柱花廊
            ['id' => 'mg_pergola_top', 'name' => '玫瑰花廊顶梁', 'type' => 'box', 'position' => [0, 3.85, -18.5], 'rotation' => [0, 0, 0], 'scale' => [16.5, 0.45, 3.2], 'color' => '#f5efe2', 'collider' => false],
            ['id' => 'mg_col_1', 'name' => '花廊石柱1', 'type' => 'cylinder', 'position' => [-7.5, 2.1, -19.6], 'rotation' => [0, 0, 0], 'scale' => [0.75, 3.2, 0.75], 'color' => '#f5efe2', 'collider' => true],
            ['id' => 'mg_col_2', 'name' => '花廊石柱2', 'type' => 'cylinder', 'position' => [7.5, 2.1, -19.6], 'rotation' => [0, 0, 0], 'scale' => [0.75, 3.2, 0.75], 'color' => '#f5efe2', 'collider' => true],
            ['id' => 'mg_col_3', 'name' => '花廊石柱3', 'type' => 'cylinder', 'position' => [-7.5, 2.1, -17.2], 'rotation' => [0, 0, 0], 'scale' => [0.75, 3.2, 0.75], 'color' => '#f5efe2', 'collider' => true],
            ['id' => 'mg_col_4', 'name' => '花廊石柱4', 'type' => 'cylinder', 'position' => [7.5, 2.1, -17.2], 'rotation' => [0, 0, 0], 'scale' => [0.75, 3.2, 0.75], 'color' => '#f5efe2', 'collider' => true],
            ['id' => 'mg_arch_n', 'name' => '北苑花藤拱门', 'type' => 'decor_arch', 'position' => [0, 0.5, -14.2], 'rotation' => [0, 0, 0], 'scale' => [1.1, 1.1, 1.1], 'color' => '#2eb872', 'collider' => false],

            // 3. 西侧·皇家修剪树篱迷宫（通透多出口，绝无死胡同）
            ['id' => 'mg_hedge_1', 'name' => '树篱北墙', 'type' => 'box', 'position' => [-17.5, 1.65, -11.5], 'rotation' => [0, 0, 0], 'scale' => [7.4, 2.3, 1.1], 'color' => '#1e8449', 'collider' => true],
            ['id' => 'mg_hedge_2', 'name' => '树篱中竖墙', 'type' => 'box', 'position' => [-17.5, 1.65, -1.0], 'rotation' => [0, 0, 0], 'scale' => [1.1, 2.3, 8.2], 'color' => '#229954', 'collider' => true],
            ['id' => 'mg_hedge_3', 'name' => '树篱南横墙', 'type' => 'box', 'position' => [-14.2, 1.65, 12.2], 'rotation' => [0, 0, 0], 'scale' => [7.2, 2.3, 1.1], 'color' => '#1e8449', 'collider' => true],
            ['id' => 'mg_umb_w', 'name' => '花园阳伞', 'type' => 'decor_umbrella', 'position' => [-15.2, 0.5, 18.8], 'rotation' => [0, 0, 0], 'scale' => [1.05, 1.05, 1.05], 'color' => '#f5b301', 'collider' => false],

            // 4. 东侧·巨型荧光蘑菇林 + 弹跳巨菇垫
            ['id' => 'mg_gmush_1', 'name' => '巨型红荧光菇', 'type' => 'decor_giant_mushroom', 'position' => [13.5, 0.5, -11.2], 'rotation' => [0, 0.3, 0], 'scale' => [1.1, 1.1, 1.1], 'color' => '#e04f5f', 'collider' => false],
            ['id' => 'mg_gmush_2', 'name' => '巨型紫荧光菇', 'type' => 'decor_giant_mushroom', 'position' => [20.5, 0.5, -3.5], 'rotation' => [0, -0.4, 0], 'scale' => [1.2, 1.2, 1.2], 'color' => '#8b5cf6', 'collider' => false],
            ['id' => 'mg_gmush_3', 'name' => '巨型蓝荧光菇', 'type' => 'decor_giant_mushroom', 'position' => [13.8, 0.5, 12.2], 'rotation' => [0, 0.7, 0], 'scale' => [1.05, 1.05, 1.05], 'color' => '#38bdf8', 'collider' => false],
            ['id' => 'mg_gmush_4', 'name' => '巨型金荧光菇', 'type' => 'decor_giant_mushroom', 'position' => [21.5, 0.5, 13.5], 'rotation' => [0, 1.1, 0], 'scale' => [1.0, 1.0, 1.0], 'color' => '#f5b301', 'collider' => false],
            ['id' => 'mg_jump_n', 'name' => '弹性巨菇垫N', 'type' => 'bounce', 'position' => [0, 0.68, -9.5], 'rotation' => [0, 0, 0], 'scale' => [2.4, 0.36, 2.4], 'color' => '#e04f5f', 'collider' => true, 'props' => ['power' => 14.5]],
            ['id' => 'mg_jump_s', 'name' => '弹性巨菇垫S', 'type' => 'bounce', 'position' => [0, 0.68, 2.2], 'rotation' => [0, 0, 0], 'scale' => [2.4, 0.36, 2.4], 'color' => '#e04f5f', 'collider' => true, 'props' => ['power' => 14.5]],
        ];

        // 东西两侧通往中央古树二层树屋的免跳直走木梯
        $stairs = array_merge(
            self::buildStaircase('mg_st_w', -9.8, -3.5, 'e', 3.4, '#b07b48'),
            self::buildStaircase('mg_st_e', 9.8, -3.5, 'w', 3.4, '#b07b48')
        );

        $props = [
            // 北苑花廊周边
            ['prop_crate', -11.0, 0.5, -22.0], ['prop_crate', -16.2, 0.5, -21.8], ['prop_barrel', -22.6, 0.5, -21.8], ['prop_barrel', -22.6, 0.5, -16.8],
            ['prop_chair', 11.0, 0.5, -22.0], ['prop_chair', 16.2, 0.5, -21.8], ['prop_bush', 22.6, 0.5, -21.8], ['prop_bush', 22.6, 0.5, -16.8],
            ['prop_lamp', -3.6, 0.5, -21.2], ['prop_lamp', 3.6, 0.5, -21.2], ['prop_mushroom', 0.0, 0.5, -21.8],
            // 西侧树篱迷宫与周边
            ['prop_bush', -21.0, 0.5, -8.5], ['prop_bush', -14.8, 0.5, -7.8], ['prop_mushroom', -21.5, 0.5, -3.5],
            ['prop_lamp', -22.8, 0.5, 4.5], ['prop_barrel', -19.2, 0.5, 9.2], ['prop_crate', -14.2, 0.5, 6.5],
            ['prop_bush', -11.8, 0.5, -10.5], ['prop_chair', -12.5, 0.5, 1.5],
            // 东侧萤火巨菇林
            ['prop_mushroom', 16.0, 0.5, -10.5], ['prop_mushroom', 20.5, 0.5, -9.2], ['prop_mushroom', 22.8, 0.5, -0.5],
            ['prop_lamp', 22.8, 0.5, 4.5], ['prop_bush', 18.8, 0.5, 6.8], ['prop_mushroom', 15.2, 0.5, 9.8],
            ['prop_lamp', 20.5, 0.5, 9.8], ['prop_barrel', 11.2, 0.5, -8.2],
            // 南侧果园仓库与花亭
            ['prop_barrel', -22.4, 0.5, 18.0], ['prop_barrel', -22.4, 0.5, 22.0], ['prop_crate', -16.8, 0.5, 22.2],
            ['prop_crate', -10.2, 0.5, 22.2], ['prop_lamp', -9.2, 0.5, 16.5], ['prop_bush', -18.5, 0.5, 15.8],
            ['prop_chair', 22.4, 0.5, 18.0], ['prop_chair', 22.4, 0.5, 22.0], ['prop_bush', 16.8, 0.5, 22.2],
            ['prop_bush', 10.2, 0.5, 22.2], ['prop_lamp', 9.2, 0.5, 16.5], ['prop_mushroom', 18.5, 0.5, 16.0],
            // 中央古树二层树屋摆设 (y = 3.02)
            ['prop_mushroom', -3.8, 3.02, -1.5], ['prop_lamp', -2.0, 3.02, -6.2], ['prop_chair', 3.8, 3.02, -1.5], ['prop_bush', 2.0, 3.02, -6.2],
        ];

        foreach ($decorAndArch as $a) $objs[] = $a;
        foreach ($stairs as $st) $objs[] = $st;
        foreach ($props as $idx => $p) {
            $type = $p[0];
            $objs[] = [
                'id' => 'mg_p_' . $idx,
                'name' => self::propLabels('magic_garden')[$type] ?? $type,
                'type' => $type,
                'position' => [$p[1], $p[2], $p[3]],
                'rotation' => [0, ($idx % 4) * 1.57, 0],
                'scale' => [1, 1, 1],
                'color' => $pal[$type] ?? '#229954',
                'collider' => true,
            ];
        }

        $scene['objects'] = $objs;
        return $scene;
    }
}
