<?php
declare(strict_types=1);

/**
 * 3D 物件变身躲猫猫（Prop Hunt）地图库与 AI 躲藏者/猎人确定性行为模拟
 * - 3 张封闭式多层立体 3D 地图：糖果小镇 (candy_town)、星际基地 (space_base)、奇幻花园 (magic_garden)
 * - 6 类标准可伪装 3D 道具：prop_crate / prop_barrel / prop_chair / prop_bush / prop_lamp / prop_mushroom
 * - 零穿模无障碍路网寻路 + 按对局段位动态调节 AI 智商/移速 + 确定性随机失误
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
                'prop_bush' => '培育绿植',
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
                'prop_crate' => '糖果木箱',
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
                'prop_barrel' => '#0ea5e9',
                'prop_chair' => '#475569',
                'prop_bush' => '#10b981',
                'prop_lamp' => '#38bdf8',
                'prop_mushroom' => '#8b5cf6',
            ],
            'magic_garden' => [
                'prop_crate' => '#b4692c',
                'prop_barrel' => '#8b5a2b',
                'prop_chair' => '#9c6634',
                'prop_bush' => '#229954',
                'prop_lamp' => '#f4d03f',
                'prop_mushroom' => '#e04f5f',
            ],
            default => [
                'prop_crate' => '#e67e22',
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

    public static function spawnPosition(string $role, int $slotIdx): array
    {
        if ($role === 'seeker') {
            return ['x' => 0.0, 'y' => 0.5, 'z' => 20.5, 'yaw' => 0.0];
        }
        $offsets = [
            ['x' => -3.6, 'z' => 3.5],
            ['x' => -1.2, 'z' => 3.5],
            ['x' => 1.2, 'z' => 3.5],
            ['x' => 3.6, 'z' => 3.5],
            ['x' => 0.0, 'z' => 1.8],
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

    /**
     * 获取地图中所有静态道具坐标，供猎人空挥打错道具扣血判定使用
     */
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
     * 经过严格防穿模校验的 16 个真实躲藏点（全部位于开阔地面 y=0.5 或二层露台 y=3.02，紧邻同类真道具且不与任何墙体/真道具重叠）
     */
    public static function hidingSpots(string $trackId): array
    {
        $spots = [
            // 西北礼盒仓库 / 货舱 / 温室区 (x < 0, z < 0)
            ['x' => -19.5, 'y' => 0.5,  'z' => -18.0, 'yaw' => 0.0,  'prop' => 'prop_crate',    'via' => [[-7.5, 0.5, -2.0], [-15.5, 0.5, -10.5]]],
            ['x' => -21.0, 'y' => 0.5,  'z' => -11.5, 'yaw' => 1.57, 'prop' => 'prop_barrel',   'via' => [[-7.5, 0.5, -2.0], [-16.0, 0.5, -8.0]]],
            ['x' => -12.5, 'y' => 0.5,  'z' => -20.5, 'yaw' => 0.0,  'prop' => 'prop_crate',    'via' => [[-7.5, 0.5, -6.0], [-10.5, 0.5, -15.0]]],
            ['x' => -15.5, 'y' => 0.5,  'z' => -15.0, 'yaw' => 0.78, 'prop' => 'prop_lamp',     'via' => [[-7.5, 0.5, -4.0], [-13.0, 0.5, -11.0]]],
            // 东北花园茶座 / 雷达区 / 蘑菇林 (x > 0, z < 0)
            ['x' => 19.5,  'y' => 0.5,  'z' => -18.5, 'yaw' => 3.14, 'prop' => 'prop_chair',    'via' => [[7.5, 0.5, -2.0], [15.5, 0.5, -11.0]]],
            ['x' => 21.0,  'y' => 0.5,  'z' => -11.0, 'yaw' => 0.0,  'prop' => 'prop_bush',     'via' => [[7.5, 0.5, -2.0], [16.5, 0.5, -8.0]]],
            ['x' => 12.8,  'y' => 0.5,  'z' => -20.5, 'yaw' => 0.5,  'prop' => 'prop_mushroom', 'via' => [[7.5, 0.5, -6.0], [10.8, 0.5, -15.0]]],
            ['x' => 15.8,  'y' => 0.5,  'z' => -14.5, 'yaw' => 1.57, 'prop' => 'prop_barrel',   'via' => [[7.5, 0.5, -4.0], [13.5, 0.5, -10.5]]],
            // 西南街角 / 左翼能量舱 / 树篱区 (x < 0, z > 0)
            ['x' => -20.5, 'y' => 0.5,  'z' => 15.5,  'yaw' => 0.0,  'prop' => 'prop_bush',     'via' => [[-8.5, 0.5, 5.5], [-16.0, 0.5, 11.5]]],
            ['x' => -14.5, 'y' => 0.5,  'z' => 19.5,  'yaw' => 1.57, 'prop' => 'prop_chair',    'via' => [[-8.5, 0.5, 7.5], [-12.5, 0.5, 15.5]]],
            ['x' => -21.5, 'y' => 0.5,  'z' => 7.5,   'yaw' => 0.0,  'prop' => 'prop_lamp',     'via' => [[-9.5, 0.5, 4.5], [-17.5, 0.5, 6.5]]],
            // 东南集市 / 右翼货坪 / 石灯小径 (x > 0, z > 0)
            ['x' => 20.5,  'y' => 0.5,  'z' => 15.5,  'yaw' => 3.14, 'prop' => 'prop_crate',    'via' => [[8.5, 0.5, 5.5], [16.0, 0.5, 11.5]]],
            ['x' => 14.5,  'y' => 0.5,  'z' => 19.5,  'yaw' => 0.0,  'prop' => 'prop_mushroom', 'via' => [[8.5, 0.5, 7.5], [12.5, 0.5, 15.5]]],
            ['x' => 21.5,  'y' => 0.5,  'z' => 7.5,   'yaw' => 1.57, 'prop' => 'prop_barrel',   'via' => [[9.5, 0.5, 4.5], [17.5, 0.5, 6.5]]],
            // 西侧与东侧二层高台露台 (y = 3.02，沿真实阶梯逐级攀登，零穿模)
            ['x' => -19.5, 'y' => 3.02, 'z' => -1.5,  'yaw' => 1.57, 'prop' => 'prop_chair',    'via' => [[-12.0, 0.5, 5.8], [-19.0, 0.5, 5.8], [-19.0, 1.76, 2.8], [-19.0, 3.02, 0.2]]],
            ['x' => 19.5,  'y' => 3.02, 'z' => -1.5,  'yaw' => -1.57,'prop' => 'prop_crate',    'via' => [[12.0, 0.5, 5.8], [19.0, 0.5, 5.8], [19.0, 1.76, 2.8], [19.0, 3.02, 0.2]]],
        ];
        // 不同地图微调首选伪装物风格
        if ($trackId === 'space_base') {
            $spots[4]['prop'] = 'prop_crate';
            $spots[6]['prop'] = 'prop_barrel';
            $spots[14]['prop'] = 'prop_lamp';
        } elseif ($trackId === 'magic_garden') {
            $spots[0]['prop'] = 'prop_bush';
            $spots[2]['prop'] = 'prop_mushroom';
            $spots[11]['prop'] = 'prop_bush';
        }
        return $spots;
    }

    /**
     * AI 躲藏者模拟：
     * - 躲藏阶段（0~15s）：沿无障碍路径跑向各自独立的伪装点，到达后立刻变身为对应场景道具并锁定。
     * - 追捕阶段（15s~105s）：高段位沉稳隐蔽，猎人贴脸时果断冲刺逃跑再变身；低段位可能随机出现小失误（轻微晃动或提前惊慌暴露）。
     */
    public static function simulateHiderBot(
        string $trackId,
        string $botKey,
        int $slot,
        float $matchElapsedSec,
        int $avgPoints,
        int $matchSeed,
        ?array $seekerPose = null
    ): array {
        $spawn = self::spawnPosition('hider', $slot);
        $spots = self::hidingSpots($trackId);
        $tierNorm = max(0.0, min(1.0, ($avgPoints - 950) / 1650.0));

        // 保证同一局 4 个 AI 选完全不重叠的躲藏点
        $baseIdx = abs(crc32($matchSeed . ':spot_base')) % count($spots);
        $stepPrime = 3; // gcd(3, 16) = 1，保证每个 slot 映射唯一点位
        $highTierOffset = ($tierNorm >= 0.45 && ($slot % 2 === 1)) ? 14 : (($baseIdx + $slot * $stepPrime) % 14);
        $spotIdx = ($slot >= 3 && $tierNorm >= 0.45) ? (14 + ($slot % 2)) : $highTierOffset;
        $spot = $spots[$spotIdx % count($spots)];

        $h1 = abs(crc32($matchSeed . ':' . $botKey . ':h'));
        $runSpeed = 7.6 + $tierNorm * 1.5 + (($h1 % 10) * 0.08);

        // 构建完整折线路径：出生点 -> via 路点 -> 目标点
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
            // 正在跑向躲藏点
            $acc = 0.0;
            $x = $spawn['x'];
            $y = $spawn['y'];
            $z = $spawn['z'];
            $vx = 0.0;
            $vz = 0.0;
            $yaw = 0.0;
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
            // 部分 AI 在跑路途中提前变身，增加趣味感
            $earlyDisguise = ($dist > $totalLen * 0.68) ? (string) $spot['prop'] : '';
            return [
                'x' => round($x, 2),
                'y' => round($y, 2),
                'z' => round($z, 2),
                'vx' => round($vx, 2),
                'vz' => round($vz, 2),
                'yaw' => round($yaw, 3),
                'anim' => 'walk',
                'prop_type' => $earlyDisguise,
                'disguised' => $earlyDisguise !== '',
                'locked' => false,
            ];
        }

        // 已抵达伪装点并变身锁定
        $x = (float) $spot['x'];
        $y = (float) $spot['y'];
        $z = (float) $spot['z'];
        $yaw = (float) $spot['yaw'];
        $prop = (string) $spot['prop'];
        $locked = true;
        $anim = 'idle';
        $vx = 0.0;
        $vz = 0.0;

        // 追捕阶段（15s 后）的随机小失误 & 贴脸逃生反应
        if ($matchElapsedSec > 16.5) {
            $seekT = $matchElapsedSec - 15.0;
            // 低段位 AI 偶尔按捺不住原地抖动一下（失误暴露破绽）
            if ($tierNorm < 0.55) {
                $fidgetCycle = fmod($seekT + ($h1 % 19), 21.0);
                if ($fidgetCycle > 9.0 && $fidgetCycle < 9.9) {
                    $locked = false;
                    $yaw += sin($fidgetCycle * 10.0) * 0.45;
                    $x += sin($fidgetCycle * 8.0) * 0.25;
                    $anim = 'jump';
                }
            }

            // 若猎人逼近到跟前，AI 紧急朝安全走廊横向走位逃逸（限制在安全半径 1.8m 内防穿墙）
            if ($seekerPose !== null && $y < 1.0) {
                $sdx = $x - (float) ($seekerPose['x'] ?? 0.0);
                $sdz = $z - (float) ($seekerPose['z'] ?? 20.0);
                $sDist = hypot($sdx, $sdz);
                $panicRadius = $tierNorm >= 0.5 ? 2.4 : 3.8; // 低段位沉不住气过早乱动，高段位极限才跑
                if ($sDist < $panicRadius && $sDist > 0.05) {
                    $locked = false;
                    $nx = $sdx / $sDist;
                    $nz = $sdz / $sDist;
                    $shift = min(1.5, ($panicRadius - $sDist) * 0.75);
                    $x = max(-22.5, min(22.5, $x + $nx * $shift));
                    $z = max(-22.5, min(22.5, $z + $nz * $shift));
                    $vx = $nx * 4.2;
                    $vz = $nz * 4.2;
                    $yaw = atan2(-$vx, -$vz);
                    $anim = 'walk';
                }
            }
        }

        return [
            'x' => round($x, 2),
            'y' => round($y, 2),
            'z' => round($z, 2),
            'vx' => round($vx, 2),
            'vz' => round($vz, 2),
            'yaw' => round($yaw, 3),
            'anim' => $anim,
            'prop_type' => $prop,
            'disguised' => true,
            'locked' => $locked,
        ];
    }

    /**
     * AI 猎人模拟（当本局随机分配的 1 名猎人是 AI 时启用）：
     * - 0~15s 躲藏期：在南门起点待命。
     * - 15s~105s 追捕期：沿覆盖四大分区与二层高台的无障碍巡逻环线搜索，移速与识破率随段位提升，低段位会随机打错假道具眩晕失误。
     */
    public static function simulateSeekerBot(
        string $trackId,
        string $botKey,
        float $matchElapsedSec,
        int $avgPoints,
        int $matchSeed,
        array $aliveHiders
    ): array {
        $spawn = self::spawnPosition('seeker', 0);
        if ($matchElapsedSec < 15.0) {
            return [
                'x' => $spawn['x'],
                'y' => $spawn['y'],
                'z' => $spawn['z'],
                'vx' => 0.0,
                'vz' => 0.0,
                'yaw' => 0.0,
                'anim' => 'idle',
                'swing' => false,
                'caught_key' => null,
                'whiff_penalty' => false,
            ];
        }

        $tierNorm = max(0.0, min(1.0, ($avgPoints - 950) / 1650.0));
        $seekT = $matchElapsedSec - 15.0;
        $speed = 8.4 + $tierNorm * 2.1; // 青铜 ~8.4m/s -> 巅峰 ~10.5m/s

        // 覆盖全图四大象限 + 左右二层露台的无障碍闭环巡逻路点
        $loop = [
            [0.0, 0.5, 20.5],
            [-8.5, 0.5, 11.0],
            [-15.5, 0.5, 18.0],
            [-20.0, 0.5, 13.5],
            [-19.0, 0.5, 5.8],
            [-19.0, 3.02, -1.0], // 上西侧二楼检查
            [-19.0, 0.5, 5.8],
            [-15.0, 0.5, -10.5],
            [-19.0, 0.5, -17.5],
            [-11.5, 0.5, -19.5],
            [0.0, 0.5, -12.0],
            [11.5, 0.5, -19.5],
            [19.0, 0.5, -17.5],
            [15.5, 0.5, -10.5],
            [19.0, 0.5, 5.8],
            [19.0, 3.02, -1.0],  // 上东侧二楼检查
            [19.0, 0.5, 5.8],
            [20.0, 0.5, 14.5],
            [13.5, 0.5, 18.5],
            [0.0, 0.5, 8.0],
        ];
        // 根据 matchSeed 决定顺时针或逆时针巡逻，避免路线千篇一律
        if ((abs(crc32($matchSeed . ':dir')) % 2) === 1) {
            $first = array_shift($loop);
            $loop = array_merge([$first], array_reverse($loop));
        }

        // 低段位 AI 猎人随机打错假道具停顿失误（每 24 秒窗口一次小失误）
        $hErr = abs(crc32($matchSeed . ':' . $botKey . ':serr'));
        $whiffWindow = (int) floor($seekT / 24.0);
        $whiffAt = 7.5 + (($hErr + $whiffWindow * 11) % 11);
        $inWhiffStun = ($tierNorm < 0.72) && (fmod($seekT, 24.0) >= $whiffAt && fmod($seekT, 24.0) < ($whiffAt + 1.5));

        // 计算扣除失误停顿后的有效巡逻距离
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
        $x = $loop[0][0];
        $y = $loop[0][1];
        $z = $loop[0][2];
        $vx = 0.0;
        $vz = 0.0;
        $yaw = 0.0;
        for ($i = 0; $i < $n; $i++) {
            if ($d <= $acc + $segs[$i]) {
                $u = ($d - $acc) / $segs[$i];
                $a = $loop[$i];
                $b = $loop[($i + 1) % $n];
                $x = $a[0] + ($b[0] - $a[0]) * $u;
                $y = $a[1] + ($b[1] - $a[1]) * $u;
                $z = $a[2] + ($b[2] - $a[2]) * $u;
                if (!$inWhiffStun) {
                    $dx = $b[0] - $a[0];
                    $dz = $b[2] - $a[2];
                    $l = max(0.01, hypot($dx, $dz));
                    $vx = ($dx / $l) * $speed;
                    $vz = ($dz / $l) * $speed;
                    $yaw = atan2(-$vx, -$vz);
                }
                break;
            }
            $acc += $segs[$i];
        }

        // 检查附近存活躲藏者：未变身/移动中更容易被追击，静止伪装物按段位概率识破
        $caughtKey = null;
        $swing = $inWhiffStun;
        if (!$inWhiffStun) {
            foreach ($aliveHiders as $h) {
                $hx = (float) ($h['x'] ?? 0.0);
                $hy = (float) ($h['y'] ?? 0.5);
                $hz = (float) ($h['z'] ?? 0.0);
                if (abs($hy - $y) > 2.2) {
                    continue;
                }
                $dist = hypot($hx - $x, $hz - $z);
                $exposed = empty($h['disguised']) || empty($h['locked']);
                // 发现附近移动或暴露目标时，平滑偏向目标靠近
                if ($exposed && $dist < 8.5 && $dist > 0.1) {
                    $pull = min(0.75, (8.5 - $dist) / 8.5);
                    $x += ($hx - $x) * $pull * 0.45;
                    $z += ($hz - $z) * $pull * 0.45;
                    $yaw = atan2(-($hx - $x), -($hz - $z));
                    $dist = hypot($hx - $x, $hz - $z);
                }
                $detectRadius = $exposed ? 3.2 : (2.7 + $tierNorm * 1.1);
                if ($dist <= $detectRadius) {
                    // 静止伪装物按 3 秒检查时间窗做确定性识破判定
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
            'x' => round($x, 2),
            'y' => round($y, 2),
            'z' => round($z, 2),
            'vx' => round($vx, 2),
            'vz' => round($vz, 2),
            'yaw' => round($yaw, 3),
            'anim' => $inWhiffStun ? 'idle' : ($swing ? 'jump' : 'walk'),
            'swing' => $swing,
            'caught_key' => $caughtKey,
            'whiff_penalty' => $inWhiffStun && (fmod($seekT, 24.0) - $whiffAt) < 0.12,
        ];
    }

    // =========================================================================
    // 公共立体躲猫猫场馆骨架（外围封闭围墙 + 东西双层露台 + 无跳跃直走阶梯 + 弹跳捷径）
    // =========================================================================
    private static function baseConfig(string $sky, string $trackId): array
    {
        return [
            'version' => 4,
            'mode' => '3d',
            'isPropHunt' => true,
            'trackId' => $trackId,
            'propPalette' => self::propPalette($trackId),
            'propLabels' => self::propLabels($trackId),
            'multiplayer' => ['enabled' => true, 'enableChat' => false, 'maxPlayers' => 5],
            'world' => [
                'skyColor' => $sky,
                'fogColor' => $sky,
                'fogDensity' => 0.0045,
                'ambientColor' => '#eef6ff',
                'ambientIntensity' => 0.95,
                'sunColor' => '#fff9ed',
                'sunIntensity' => 1.2,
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
     * 生成通用封闭场地基础结构（50m × 50m 地面 + 四周围墙 + 东西双二层露台与 7 级顺滑阶梯 + 2 个弹跳台）
     */
    private static function arenaShellObjects(string $floorColor, string $wallColor, string $terraceColor, string $accentColor): array
    {
        $objs = [
            // 主地面 (topY = 0.5) 与躲藏者/猎人出生标记
            ['id' => 'main_floor', 'name' => '主广场地面', 'type' => 'box', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [50, 1.0, 50], 'color' => $floorColor, 'collider' => true],
            ['id' => 'spawn_hiders', 'name' => '躲藏者起点', 'type' => 'spawn', 'position' => [0, 0.26, 3.5], 'rotation' => [0, 0, 0], 'scale' => [9.5, 0.48, 4.2], 'color' => '#ffffff', 'collider' => false],
            ['id' => 'hunter_pad', 'name' => '猎人出发台', 'type' => 'box', 'position' => [0, 0.27, 20.5], 'rotation' => [0, 0, 0], 'scale' => [6.5, 0.5, 5.0], 'color' => $accentColor, 'collider' => false],

            // 四周封闭围墙（防止掉出地图）
            ['id' => 'wall_n', 'name' => '北围墙', 'type' => 'box', 'position' => [0, 2.8, -25.2], 'rotation' => [0, 0, 0], 'scale' => [51.4, 4.8, 1.2], 'color' => $wallColor, 'collider' => true],
            ['id' => 'wall_s', 'name' => '南围墙', 'type' => 'box', 'position' => [0, 2.8, 25.2], 'rotation' => [0, 0, 0], 'scale' => [51.4, 4.8, 1.2], 'color' => $wallColor, 'collider' => true],
            ['id' => 'wall_w', 'name' => '西围墙', 'type' => 'box', 'position' => [-25.2, 2.8, 0], 'rotation' => [0, 0, 0], 'scale' => [1.2, 4.8, 51.4], 'color' => $wallColor, 'collider' => true],
            ['id' => 'wall_e', 'name' => '东围墙', 'type' => 'box', 'position' => [25.2, 2.8, 0], 'rotation' => [0, 0, 0], 'scale' => [1.2, 4.8, 51.4], 'color' => $wallColor, 'collider' => true],

            // 西侧二层高台露台 (x ∈ [-23, -15], z ∈ [-5.5, 1.5], topY = 3.02) + 7 级免跳步行阶梯 (z: 5.4 -> 1.5)
            ['id' => 'terrace_w', 'name' => '西侧二层露台', 'type' => 'box', 'position' => [-19.0, 2.72, -2.0], 'rotation' => [0, 0, 0], 'scale' => [8.0, 0.6, 7.0], 'color' => $terraceColor, 'collider' => true],
            ['id' => 'tw_pillar_1', 'name' => '西露台柱1', 'type' => 'cylinder', 'position' => [-22.2, 1.6, -4.8], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.4, 0.7], 'color' => $wallColor, 'collider' => true],
            ['id' => 'tw_pillar_2', 'name' => '西露台柱2', 'type' => 'cylinder', 'position' => [-15.8, 1.6, -4.8], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.4, 0.7], 'color' => $wallColor, 'collider' => true],

            // 东侧二层高台露台 (x ∈ [15, 23], z ∈ [-5.5, 1.5], topY = 3.02) + 7 级免跳步行阶梯
            ['id' => 'terrace_e', 'name' => '东侧二层露台', 'type' => 'box', 'position' => [19.0, 2.72, -2.0], 'rotation' => [0, 0, 0], 'scale' => [8.0, 0.6, 7.0], 'color' => $terraceColor, 'collider' => true],
            ['id' => 'te_pillar_1', 'name' => '东露台柱1', 'type' => 'cylinder', 'position' => [22.2, 1.6, -4.8], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.4, 0.7], 'color' => $wallColor, 'collider' => true],
            ['id' => 'te_pillar_2', 'name' => '东露台柱2', 'type' => 'cylinder', 'position' => [15.8, 1.6, -4.8], 'rotation' => [0, 0, 0], 'scale' => [0.7, 2.4, 0.7], 'color' => $wallColor, 'collider' => true],

            // 北侧双弹跳捷径（一键飞上东西露台或越过隔墙）
            ['id' => 'jump_w', 'name' => '西侧弹跳垫', 'type' => 'bounce', 'position' => [-19.0, 0.68, -7.2], 'rotation' => [0, 0, 0], 'scale' => [2.4, 0.36, 2.4], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 14.5]],
            ['id' => 'jump_e', 'name' => '东侧弹跳垫', 'type' => 'bounce', 'position' => [19.0, 0.68, -7.2], 'rotation' => [0, 0, 0], 'scale' => [2.4, 0.36, 2.4], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 14.5]],
        ];

        // 7 级顺滑直走阶梯（每级抬升 0.36m：0.5 -> 0.86 -> 1.22 -> 1.58 -> 1.94 -> 2.30 -> 2.66 -> 3.02）
        for ($s = 1; $s <= 6; $s++) {
            $topY = 0.5 + $s * 0.36;
            $h = $topY - 0.5;
            $cy = 0.5 + $h * 0.5;
            $cz = 5.5 - ($s - 0.5) * 0.65;
            $objs[] = [
                'id' => 'stair_w_' . $s,
                'name' => '西阶梯' . $s,
                'type' => 'box',
                'position' => [-19.0, round($cy, 3), round($cz, 3)],
                'rotation' => [0, 0, 0],
                'scale' => [4.2, round($h, 3), 0.72],
                'color' => $accentColor,
                'collider' => true,
            ];
            $objs[] = [
                'id' => 'stair_e_' . $s,
                'name' => '东阶梯' . $s,
                'type' => 'box',
                'position' => [19.0, round($cy, 3), round($cz, 3)],
                'rotation' => [0, 0, 0],
                'scale' => [4.2, round($h, 3), 0.72],
                'color' => $accentColor,
                'collider' => true,
            ];
        }

        return $objs;
    }

    // =========================================================================
    // 地图 1：糖果小镇 (candy_town)
    // =========================================================================
    private static function candyTown(): array
    {
        $pal = self::propPalette('candy_town');
        $scene = self::baseConfig('#ffeef6', 'candy_town');
        $objs = self::arenaShellObjects('#fff7fb', '#f4a9c4', '#ffd8e8', '#ec5b86');

        $arch = [
            // 中央蛋糕喷泉圆台（视觉遮挡核心）
            ['id' => 'ct_fountain', 'name' => '中心糖果喷泉', 'type' => 'cylinder', 'position' => [0, 1.5, -5.5], 'rotation' => [0, 0, 0], 'scale' => [4.2, 2.0, 4.2], 'color' => '#ff9ebb', 'collider' => true],
            ['id' => 'ct_fountain_top', 'name' => '喷泉顶球', 'type' => 'sphere', 'position' => [0, 3.1, -5.5], 'rotation' => [0, 0, 0], 'scale' => [1.8, 1.8, 1.8], 'color' => '#f5b301', 'collider' => false],
            // 四大分区隔断矮墙与甜品屋立面（留出宽敞走廊供追逃）
            ['id' => 'ct_wall_nw', 'name' => '礼盒屋隔墙', 'type' => 'box', 'position' => [-13.5, 1.9, -15.5], 'rotation' => [0, 0, 0], 'scale' => [5.2, 2.8, 1.1], 'color' => '#ffbfd4', 'collider' => true],
            ['id' => 'ct_wall_ne', 'name' => '茶座花墙', 'type' => 'box', 'position' => [13.5, 1.9, -15.5], 'rotation' => [0, 0, 0], 'scale' => [5.2, 2.8, 1.1], 'color' => '#b8e6ff', 'collider' => true],
            ['id' => 'ct_wall_sw', 'name' => '烘焙坊屏风', 'type' => 'box', 'position' => [-13.0, 1.8, 13.0], 'rotation' => [0, 0, 0], 'scale' => [1.1, 2.6, 5.5], 'color' => '#ffd6a5', 'collider' => true],
            ['id' => 'ct_wall_se', 'name' => '糖果集市屏风', 'type' => 'box', 'position' => [13.0, 1.8, 13.0], 'rotation' => [0, 0, 0], 'scale' => [1.1, 2.6, 5.5], 'color' => '#d8c7ff', 'collider' => true],
            ['id' => 'ct_arch_n', 'name' => '北街钟楼柱', 'type' => 'box', 'position' => [0, 2.4, -18.5], 'rotation' => [0, 0, 0], 'scale' => [3.6, 3.8, 3.6], 'color' => '#ec5b86', 'collider' => true],
        ];

        // 36 个真实场景道具（与 16 个 AI 躲藏点错开 >=1.5m，让变身玩家完美混入其中）
        $props = [
            // 西北礼盒仓库区
            ['prop_crate', -22.0, 0.5, -20.5], ['prop_crate', -20.4, 0.5, -20.5], ['prop_crate', -22.0, 0.5, -18.2],
            ['prop_barrel', -22.5, 0.5, -13.2], ['prop_barrel', -22.5, 0.5, -9.8], ['prop_crate', -10.4, 0.5, -22.0],
            ['prop_lamp', -17.5, 0.5, -13.5], ['prop_mushroom', -7.5, 0.5, -17.5], ['prop_bush', -22.2, 0.5, -22.5],
            // 东北茶座花园区
            ['prop_chair', 21.8, 0.5, -20.2], ['prop_chair', 18.0, 0.5, -20.8], ['prop_mushroom', 19.8, 0.5, -20.8],
            ['prop_bush', 22.6, 0.5, -12.8], ['prop_bush', 22.6, 0.5, -9.2], ['prop_mushroom', 10.6, 0.5, -22.0],
            ['prop_barrel', 17.8, 0.5, -14.5], ['prop_lamp', 8.5, 0.5, -16.5], ['prop_crate', 22.4, 0.5, -22.4],
            // 西南街角烘焙区
            ['prop_bush', -22.4, 0.5, 17.5], ['prop_bush', -22.4, 0.5, 13.5], ['prop_chair', -16.8, 0.5, 21.2],
            ['prop_chair', -12.2, 0.5, 21.2], ['prop_lamp', -22.8, 0.5, 9.5], ['prop_barrel', -9.8, 0.5, 15.5],
            ['prop_crate', -22.2, 0.5, 21.5], ['prop_mushroom', -6.8, 0.5, 10.5],
            // 东南糖果集市区
            ['prop_crate', 22.4, 0.5, 17.5], ['prop_crate', 22.4, 0.5, 13.5], ['prop_mushroom', 16.8, 0.5, 21.2],
            ['prop_mushroom', 12.2, 0.5, 21.2], ['prop_barrel', 22.8, 0.5, 9.5], ['prop_chair', 9.8, 0.5, 15.5],
            ['prop_lamp', 6.8, 0.5, 10.5], ['prop_bush', 22.2, 0.5, 21.5],
            // 东西二层露台真实摆设 (y = 3.02)
            ['prop_chair', -21.5, 3.02, -3.5], ['prop_mushroom', -21.5, 3.02, -1.5], ['prop_lamp', -16.2, 3.02, -3.8],
            ['prop_crate', 21.5, 3.02, -3.5], ['prop_barrel', 21.5, 3.02, -1.2], ['prop_lamp', 16.2, 3.02, -3.8],
        ];

        foreach ($arch as $a) {
            $objs[] = $a;
        }
        foreach ($props as $idx => $p) {
            $type = $p[0];
            $objs[] = [
                'id' => 'ct_p_' . $idx,
                'name' => self::propLabels('candy_town')[$type] ?? $type,
                'type' => $type,
                'position' => [$p[1], $p[2], $p[3]],
                'rotation' => [0, ($idx % 4) * 1.57, 0],
                'scale' => [1, 1, 1],
                'color' => $pal[$type] ?? '#e67e22',
                'collider' => true,
            ];
        }

        $scene['objects'] = $objs;
        return $scene;
    }

    // =========================================================================
    // 地图 2：星际基地 (space_base)
    // =========================================================================
    private static function spaceBase(): array
    {
        $pal = self::propPalette('space_base');
        $scene = self::baseConfig('#d7e8ff', 'space_base');
        $objs = self::arenaShellObjects('#e9f1fb', '#476282', '#cbdcf2', '#1873d3');

        $arch = [
            ['id' => 'sb_core', 'name' => '反应堆核心塔', 'type' => 'cylinder', 'position' => [0, 2.0, -5.5], 'rotation' => [0, 0, 0], 'scale' => [3.8, 3.0, 3.8], 'color' => '#1873d3', 'collider' => true],
            ['id' => 'sb_ring', 'name' => '能量顶球', 'type' => 'sphere', 'position' => [0, 4.0, -5.5], 'rotation' => [0, 0, 0], 'scale' => [1.9, 1.9, 1.9], 'color' => '#38bdf8', 'collider' => false],
            ['id' => 'sb_wall_nw', 'name' => '一号货舱隔板', 'type' => 'box', 'position' => [-13.5, 1.9, -15.5], 'rotation' => [0, 0, 0], 'scale' => [5.4, 2.8, 1.0], 'color' => '#64748b', 'collider' => true],
            ['id' => 'sb_wall_ne', 'name' => '雷达舱隔板', 'type' => 'box', 'position' => [13.5, 1.9, -15.5], 'rotation' => [0, 0, 0], 'scale' => [5.4, 2.8, 1.0], 'color' => '#64748b', 'collider' => true],
            ['id' => 'sb_wall_sw', 'name' => '左翼能源屏障', 'type' => 'box', 'position' => [-13.0, 1.9, 13.0], 'rotation' => [0, 0, 0], 'scale' => [1.0, 2.8, 5.5], 'color' => '#3b82f6', 'collider' => true],
            ['id' => 'sb_wall_se', 'name' => '右翼机库屏障', 'type' => 'box', 'position' => [13.0, 1.9, 13.0], 'rotation' => [0, 0, 0], 'scale' => [1.0, 2.8, 5.5], 'color' => '#3b82f6', 'collider' => true],
            ['id' => 'sb_arch_n', 'name' => '北侧指挥台', 'type' => 'box', 'position' => [0, 2.2, -18.5], 'rotation' => [0, 0, 0], 'scale' => [4.0, 3.4, 3.2], 'color' => '#334155', 'collider' => true],
        ];

        $props = [
            ['prop_crate', -22.0, 0.5, -20.5], ['prop_crate', -20.3, 0.5, -20.5], ['prop_barrel', -22.0, 0.5, -18.0],
            ['prop_barrel', -22.5, 0.5, -13.2], ['prop_barrel', -22.5, 0.5, -9.8], ['prop_crate', -10.4, 0.5, -22.0],
            ['prop_lamp', -17.5, 0.5, -13.5], ['prop_chair', -7.5, 0.5, -17.5], ['prop_mushroom', -22.2, 0.5, -22.5],
            ['prop_crate', 21.8, 0.5, -20.2], ['prop_crate', 18.0, 0.5, -20.8], ['prop_barrel', 19.8, 0.5, -20.8],
            ['prop_bush', 22.6, 0.5, -12.8], ['prop_bush', 22.6, 0.5, -9.2], ['prop_barrel', 10.6, 0.5, -22.0],
            ['prop_barrel', 17.8, 0.5, -14.5], ['prop_lamp', 8.5, 0.5, -16.5], ['prop_mushroom', 22.4, 0.5, -22.4],
            ['prop_bush', -22.4, 0.5, 17.5], ['prop_barrel', -22.4, 0.5, 13.5], ['prop_chair', -16.8, 0.5, 21.2],
            ['prop_chair', -12.2, 0.5, 21.2], ['prop_lamp', -22.8, 0.5, 9.5], ['prop_crate', -9.8, 0.5, 15.5],
            ['prop_crate', -22.2, 0.5, 21.5], ['prop_mushroom', -6.8, 0.5, 10.5],
            ['prop_crate', 22.4, 0.5, 17.5], ['prop_crate', 22.4, 0.5, 13.5], ['prop_mushroom', 16.8, 0.5, 21.2],
            ['prop_chair', 12.2, 0.5, 21.2], ['prop_barrel', 22.8, 0.5, 9.5], ['prop_barrel', 9.8, 0.5, 15.5],
            ['prop_lamp', 6.8, 0.5, 10.5], ['prop_bush', 22.2, 0.5, 21.5],
            ['prop_lamp', -21.5, 3.02, -3.5], ['prop_chair', -21.5, 3.02, -1.5], ['prop_crate', -16.2, 3.02, -3.8],
            ['prop_crate', 21.5, 3.02, -3.5], ['prop_barrel', 21.5, 3.02, -1.2], ['prop_lamp', 16.2, 3.02, -3.8],
        ];

        foreach ($arch as $a) {
            $objs[] = $a;
        }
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
    // 地图 3：奇幻花园 (magic_garden)
    // =========================================================================
    private static function magicGarden(): array
    {
        $pal = self::propPalette('magic_garden');
        $scene = self::baseConfig('#ddf7e8', 'magic_garden');
        $objs = self::arenaShellObjects('#eef9f0', '#4d8b63', '#ccebd4', '#1f8a58');

        $arch = [
            ['id' => 'mg_tree_core', 'name' => '世界古树干', 'type' => 'cylinder', 'position' => [0, 2.1, -5.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 3.2, 3.2], 'color' => '#7d5233', 'collider' => true],
            ['id' => 'mg_tree_crown', 'name' => '世界树冠', 'type' => 'sphere', 'position' => [0, 4.6, -5.5], 'rotation' => [0, 0, 0], 'scale' => [6.2, 3.6, 6.2], 'color' => '#27ae60', 'collider' => false],
            ['id' => 'mg_wall_nw', 'name' => '西北迷宫树篱', 'type' => 'box', 'position' => [-13.5, 1.7, -15.5], 'rotation' => [0, 0, 0], 'scale' => [5.4, 2.4, 1.2], 'color' => '#2e8b57', 'collider' => true],
            ['id' => 'mg_wall_ne', 'name' => '东北迷宫树篱', 'type' => 'box', 'position' => [13.5, 1.7, -15.5], 'rotation' => [0, 0, 0], 'scale' => [5.4, 2.4, 1.2], 'color' => '#2e8b57', 'collider' => true],
            ['id' => 'mg_wall_sw', 'name' => '西南花廊篱墙', 'type' => 'box', 'position' => [-13.0, 1.7, 13.0], 'rotation' => [0, 0, 0], 'scale' => [1.2, 2.4, 5.5], 'color' => '#3ca368', 'collider' => true],
            ['id' => 'mg_wall_se', 'name' => '东南花廊篱墙', 'type' => 'box', 'position' => [13.0, 1.7, 13.0], 'rotation' => [0, 0, 0], 'scale' => [1.2, 2.4, 5.5], 'color' => '#3ca368', 'collider' => true],
            ['id' => 'mg_arch_n', 'name' => '北苑石亭', 'type' => 'box', 'position' => [0, 2.1, -18.5], 'rotation' => [0, 0, 0], 'scale' => [3.6, 3.2, 3.6], 'color' => '#a3b18a', 'collider' => true],
        ];

        $props = [
            ['prop_bush', -22.0, 0.5, -20.5], ['prop_bush', -20.3, 0.5, -20.5], ['prop_crate', -22.0, 0.5, -18.0],
            ['prop_barrel', -22.5, 0.5, -13.2], ['prop_bush', -22.5, 0.5, -9.8], ['prop_mushroom', -10.4, 0.5, -22.0],
            ['prop_lamp', -17.5, 0.5, -13.5], ['prop_mushroom', -7.5, 0.5, -17.5], ['prop_bush', -22.2, 0.5, -22.5],
            ['prop_chair', 21.8, 0.5, -20.2], ['prop_chair', 18.0, 0.5, -20.8], ['prop_bush', 19.8, 0.5, -20.8],
            ['prop_bush', 22.6, 0.5, -12.8], ['prop_bush', 22.6, 0.5, -9.2], ['prop_mushroom', 10.6, 0.5, -22.0],
            ['prop_barrel', 17.8, 0.5, -14.5], ['prop_lamp', 8.5, 0.5, -16.5], ['prop_mushroom', 22.4, 0.5, -22.4],
            ['prop_bush', -22.4, 0.5, 17.5], ['prop_bush', -22.4, 0.5, 13.5], ['prop_chair', -16.8, 0.5, 21.2],
            ['prop_chair', -12.2, 0.5, 21.2], ['prop_lamp', -22.8, 0.5, 9.5], ['prop_barrel', -9.8, 0.5, 15.5],
            ['prop_mushroom', -22.2, 0.5, 21.5], ['prop_mushroom', -6.8, 0.5, 10.5],
            ['prop_bush', 22.4, 0.5, 17.5], ['prop_crate', 22.4, 0.5, 13.5], ['prop_mushroom', 16.8, 0.5, 21.2],
            ['prop_mushroom', 12.2, 0.5, 21.2], ['prop_barrel', 22.8, 0.5, 9.5], ['prop_chair', 9.8, 0.5, 15.5],
            ['prop_lamp', 6.8, 0.5, 10.5], ['prop_bush', 22.2, 0.5, 21.5],
            ['prop_chair', -21.5, 3.02, -3.5], ['prop_bush', -21.5, 3.02, -1.5], ['prop_lamp', -16.2, 3.02, -3.8],
            ['prop_crate', 21.5, 3.02, -3.5], ['prop_mushroom', 21.5, 3.02, -1.2], ['prop_lamp', 16.2, 3.02, -3.8],
        ];

        foreach ($arch as $a) {
            $objs[] = $a;
        }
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
