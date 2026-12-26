<?php
declare(strict_types=1);

final class RankedTracks
{
    public static function listTracks(): array
    {
        return [
            'sky_dash' => [
                'id' => 'sky_dash',
                'name' => '云端竞速赛',
                'color' => '#1873d3',
                'goalZ' => -112.0,
                'startZ' => 0.0,
            ],
            'spin_gauntlet' => [
                'id' => 'spin_gauntlet',
                'name' => '旋风障碍赛',
                'color' => '#e08e00',
                'goalZ' => -114.0,
                'startZ' => 0.0,
            ],
            'star_circuit' => [
                'id' => 'star_circuit',
                'name' => '星环冲刺赛',
                'color' => '#6750a4',
                'goalZ' => -116.0,
                'startZ' => 0.0,
            ],
        ];
    }

    public static function pickRandomTrackId(): string
    {
        $ids = array_keys(self::listTracks());
        return $ids[random_int(0, count($ids) - 1)];
    }

    public static function buildScene(string $trackId): array
    {
        return match ($trackId) {
            'spin_gauntlet' => self::spinGauntlet(),
            'star_circuit' => self::starCircuit(),
            default => self::skyDash(),
        };
    }

    /**
     * 精准贴合真实赛道表面、桥面与弹跳弧线的 AI 模拟（零穿模 + 段位动态速度 + 随机失误）
     * 全员通过确定性种子计算，确保所有在线玩家看到完全一致的 AI 动作与失误。
     */
    public static function simulateBotPose(
        string $trackId,
        string $botKey,
        int $slot,
        float $elapsedSec,
        int $avgPoints,
        int $matchSeed
    ): array {
        $tracks = self::listTracks();
        $goalZ = (float) (($tracks[$trackId]['goalZ']) ?? -112.0);
        $totalDist = abs($goalZ);
        $startX = ($slot - 2) * 2.4;

        if ($elapsedSec <= 0.001) {
            return [
                'x' => round($startX, 2),
                'y' => 0.62,
                'z' => 0.0,
                'vx' => 0.0,
                'vz' => 0.0,
                'yaw' => 0.0,
                'anim' => 'idle',
                'progress' => 0.0,
                'finished' => false,
                'finish_sec' => null,
            ];
        }

        // 1. 按对局平均段位分动态调整 AI 基础速度与失误率
        $tierNorm = max(0.0, min(1.0, ($avgPoints - 950) / 1650.0)); // 青铜~0, 黄金~0.25, 钻石~0.6, 巅峰~1.0
        $h1 = abs(crc32($matchSeed . ':' . $botKey . ':spd'));
        $h2 = abs(crc32($matchSeed . ':' . $botKey . ':err'));
        $h3 = abs(crc32($matchSeed . ':' . $botKey . ':lane'));

        $personality = (($h1 % 100) / 100.0 - 0.45) * 1.1; // -0.50 ~ +0.60
        $baseSpeed = 6.7 + $tierNorm * 3.3 + $personality; // 青铜 ~6.4-7.4 m/s，钻石 ~8.7-9.6，巅峰 ~9.8-10.6
        $laneSign = (($h3 % 2) === 0) ? -1.0 : 1.0;
        $laneOff = ((($h3 >> 3) % 100) / 100.0 - 0.5) * 2.2; // -1.1 ~ +1.1m

        // 2. 生成 0~3 次确定性随机失误事件（高段位失误更少、恢复更快）
        $maxMistakes = $tierNorm > 0.78 ? 1 : ($tierNorm > 0.45 ? 2 : 3);
        $mistakeCount = ($h2 % ($maxMistakes + 1));
        if ($tierNorm < 0.35 && $mistakeCount === 0) {
            $mistakeCount = 1; // 低段位保证至少有 1 次小失误显得自然
        }

        $mistakes = [];
        $candidateTimes = [3.6, 6.2, 8.9, 11.4, 14.0];
        for ($i = 0; $i < $mistakeCount; $i++) {
            $pick = ($h2 + $i * 37) % count($candidateTimes);
            $tStart = $candidateTimes[$pick] + ((($h2 >> ($i * 3)) % 10) * 0.14);
            $mType = ($h2 + $i) % 3; // 0: 磕碰减速/击退, 1: 失足回弹重生, 2: 起跳犹豫停顿
            $dur = $mType === 1 ? (1.8 - $tierNorm * 0.45) : (1.15 - $tierNorm * 0.3);
            $penaltyDist = $mType === 1 ? 6.0 : ($mType === 0 ? 2.2 : 0.0);
            $mistakes[] = [
                't0' => $tStart,
                't1' => $tStart + $dur,
                'type' => $mType,
                'penalty' => $penaltyDist,
            ];
        }
        usort($mistakes, static fn (array $a, array $b): int => $a['t0'] <=> $b['t0']);

        // 计算考虑失误后的有效行进距离 s(t) 与瞬间速度/状态（保证全区间连续无瞬移）
        $evalDist = static function (float $t) use ($baseSpeed, $mistakes, $tierNorm, $h1, $totalDist): array {
            // 高段位 AI 偶尔发动翻滚加速冲刺
            $rollPhase = fmod($t + (($h1 % 30) * 0.1), 5.6);
            $isRoll = ($tierNorm >= 0.2 && $rollPhase > 1.2 && $rollPhase < (1.2 + 0.65 + $tierNorm * 0.25));
            $rollBonus = $tierNorm >= 0.2 ? ($t * 0.55 * $tierNorm) : 0.0;
            $d = $t * $baseSpeed + $rollBonus;
            $speedNow = $baseSpeed * ($isRoll ? 1.42 : 1.0);
            $state = $isRoll ? 'roll' : 'walk';

            foreach ($mistakes as $m) {
                $dur = max(0.01, $m['t1'] - $m['t0']);
                $pauseRate = ($m['type'] === 2) ? 0.82 : 1.0;
                if ($t >= $m['t1']) {
                    $d -= ($dur * $baseSpeed * $pauseRate + $m['penalty']);
                } elseif ($t > $m['t0']) {
                    $frac = ($t - $m['t0']) / $dur;
                    $d -= ($t - $m['t0']) * $baseSpeed * $pauseRate;
                    if ($m['type'] === 0) {
                        // 被横杆/弹力柱击退后平滑爬起（连续无瞬移）
                        $d -= 0.5 * (1.0 - cos($frac * M_PI)) * $m['penalty'];
                        $speedNow = -1.6;
                        $state = 'jump';
                    } elseif ($m['type'] === 1) {
                        // 失足回弹回到前一段位置（连续过渡）
                        $d -= $frac * $m['penalty'];
                        $speedNow = -2.0;
                        $state = 'jump';
                    } else {
                        // 障碍前犹豫减速停顿
                        $speedNow = $baseSpeed * (1.0 - $pauseRate);
                        $state = 'idle';
                    }
                    break;
                }
            }
            $d = max(0.0, min($totalDist, $d));
            return [$d, $speedNow, $state];
        };

        [$dist, $spdNow, $baseAnim] = $evalDist($elapsedSec);
        $z = -$dist;
        $finished = ($dist >= $totalDist - 0.1);
        if ($finished) {
            $z = $goalZ;
            $spdNow = 0.0;
            $baseAnim = 'idle';
        }

        // 3. 按当前赛道精确映射 (x, y, anim)，严格贴合每个平台高度、绕开障碍柱、对齐移动桥与弹跳弧线
        $sample = self::sampleTrackSurface($trackId, $z, $elapsedSec, $startX, $laneSign, $laneOff);
        $x = $sample['x'];
        $y = $sample['y'];
        $anim = $finished ? 'idle' : ($sample['force_jump'] ? 'jump' : $baseAnim);

        // 用微小时间步差分计算真实朝向 yaw 与速度 (vx, vz)
        $dt = 0.08;
        [$dist2] = $evalDist(max(0.0, $elapsedSec + $dt));
        $z2 = -$dist2;
        $sample2 = self::sampleTrackSurface($trackId, $z2, $elapsedSec + $dt, $startX, $laneSign, $laneOff);
        $vx = $finished ? 0.0 : (($sample2['x'] - $x) / $dt);
        $vz = $finished ? 0.0 : (($z2 - $z) / $dt);
        $yaw = (hypot($vx, $vz) > 0.25) ? atan2(-$vx, -$vz) : 0.0;

        return [
            'x' => round($x, 2),
            'y' => round($y, 2),
            'z' => round($z, 2),
            'vx' => round($vx, 2),
            'vz' => round($vz, 2),
            'yaw' => round($yaw, 3),
            'anim' => $anim,
            'progress' => round(max(0.0, min(1.0, $dist / $totalDist)), 4),
            'finished' => $finished,
        ];
    }

    private static function smoothStep(float $a, float $b, float $v): float
    {
        if (abs($b - $a) < 1e-6) {
            return $v >= $b ? 1.0 : 0.0;
        }
        $t = max(0.0, min(1.0, ($v - $a) / ($b - $a)));
        return $t * $t * (3.0 - 2.0 * $t);
    }

    private static function jumpArc(float $z, float $zFrom, float $zTo, float $yFrom, float $yTo, float $peakExtra): array
    {
        $t = max(0.0, min(1.0, ($z - $zFrom) / ($zTo - $zFrom)));
        $baseY = $yFrom + ($yTo - $yFrom) * $t;
        $arc = 4.0 * $t * (1.0 - $t) * $peakExtra;
        return ['y' => $baseY + $arc, 'jump' => true];
    }

    private static function sampleTrackSurface(string $trackId, float $z, float $t, float $startX, float $laneSign, float $laneOff): array
    {
        $forceJump = false;

        if ($trackId === 'spin_gauntlet') {
            $baseLaneX = $laneOff * 1.4;
            $mvOff = max(-1.2, min(1.2, $laneOff * 0.75));
            $finX = max(-1.4, min(1.4, $laneOff * 0.9));
            $x = $startX * (1.0 - self::smoothStep(0.0, -8.0, $z)) + $baseLaneX * self::smoothStep(0.0, -8.0, $z);
            $y = 0.6;
            if ($z > -5.0) {
                $y = 0.6;
            } elseif ($z > -6.2) {
                $j = self::jumpArc($z, -5.0, -6.2, 0.6, 0.5, 0.9);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -32.0) {
                $y = 0.5;
                // 跳过 z=-13 和 z=-24 两道大旋风横杆
                if ($z <= -11.4 && $z >= -14.6) {
                    $y += sin(((-11.4 - $z) / 3.2) * M_PI) * 1.9;
                    $forceJump = true;
                } elseif ($z <= -22.4 && $z >= -25.6) {
                    $y += sin(((-22.4 - $z) / 3.2) * M_PI) * 1.9;
                    $forceJump = true;
                }
                $x = max(-5.4, min(5.4, $x));
            } elseif ($z > -33.2) {
                $x = max(-5.4, min(5.4, $baseLaneX));
                $j = self::jumpArc($z, -32.0, -33.2, 0.5, 0.9, 1.3);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -41.0) {
                $y = 0.9;
                $mv1X = sin($t * 1.6) * 4.2 + $mvOff;
                $w = self::smoothStep(-35.0, -41.0, $z);
                $x = max(-5.4, min(5.4, $baseLaneX * (1.0 - $w) + $mv1X * $w));
            } elseif ($z > -45.2) {
                $mv1X = sin($t * 1.6) * 4.2 + $mvOff;
                $startEdgeX = max(-5.4, min(5.4, $mv1X));
                $w = self::smoothStep(-41.0, -45.2, $z);
                $x = $startEdgeX * (1.0 - $w) + $mv1X * $w;
                $j = self::jumpArc($z, -41.0, -45.2, 0.9, 1.2, 2.0);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -50.8) {
                $x = sin($t * 1.6) * 4.2 + $mvOff;
                $y = 1.2;
            } elseif ($z > -54.2) {
                $x1 = sin($t * 1.6) * 4.2 + $mvOff;
                $x2 = sin($t * -1.7) * 4.2 + $mvOff;
                $w = self::smoothStep(-50.8, -54.2, $z);
                $x = $x1 * (1.0 - $w) + $x2 * $w;
                $j = self::jumpArc($z, -50.8, -54.2, 1.2, 1.6, 1.9);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -59.8) {
                $x = sin($t * -1.7) * 4.2 + $mvOff;
                $y = 1.6;
            } elseif ($z > -63.2) {
                $x1 = sin($t * -1.7) * 4.2 + $mvOff;
                $x2 = sin($t * 1.8) * 4.2 + $mvOff;
                $w = self::smoothStep(-59.8, -63.2, $z);
                $x = $x1 * (1.0 - $w) + $x2 * $w;
                $j = self::jumpArc($z, -59.8, -63.2, 1.6, 2.0, 1.9);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -68.8) {
                $x = sin($t * 1.8) * 4.2 + $mvOff;
                $y = 2.0;
            } elseif ($z > -71.8) {
                $x1 = sin($t * 1.8) * 4.2 + $mvOff;
                $w = self::smoothStep(-68.8, -71.8, $z);
                $x = $x1 * (1.0 - $w) + $finX * $w;
                $j = self::jumpArc($z, -68.8, -71.8, 2.0, 2.3, 1.6);
                $y = $j['y']; $forceJump = true;
            } else {
                // cp_2 & 终极弹球道：严格避开 (±3.4, -88) 弹力鼓，跳过 z=-99 高速杆
                $y = 2.3;
                $x = $finX;
                if ($z <= -97.4 && $z >= -100.6) {
                    $y += sin(((-97.4 - $z) / 3.2) * M_PI) * 1.9;
                    $forceJump = true;
                }
            }
            return ['x' => $x, 'y' => $y, 'force_jump' => $forceJump];
        }

        if ($trackId === 'star_circuit') {
            $lane1X = max(-2.8, min(2.8, $laneOff * 1.2));
            $islandX = $laneSign * 4.2 + max(-1.2, min(1.2, $laneOff * 0.55));
            $movOff = max(-1.3, min(1.3, $laneOff * 0.7));
            $finX = max(-1.2, min(1.2, $laneOff * 0.8));
            $x = $startX * (1.0 - self::smoothStep(0.0, -7.0, $z)) + $lane1X * self::smoothStep(0.0, -7.0, $z);
            $y = 0.6;
            if ($z > -5.0) {
                $y = 0.6;
            } elseif ($z > -6.2) {
                $j = self::jumpArc($z, -5.0, -6.2, 0.6, 0.5, 0.9);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -30.0) {
                $y = 0.5;
                $x = max(-4.0, min(4.0, $x));
                // 跳过 z=-22 脉冲激光
                if ($z <= -20.4 && $z >= -23.6) {
                    $y += sin(((-20.4 - $z) / 3.2) * M_PI) * 1.7;
                    $forceJump = true;
                }
            } elseif ($z > -31.2) {
                $x = $lane1X;
                $j = self::jumpArc($z, -30.0, -31.2, 0.5, 1.1, 1.0);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -34.0) {
                $x = $lane1X;
                $y = 1.1;
            } elseif ($z > -41.5) {
                // 星云弹跳台高空抛物线飞跃至星环高台 (y=1.1 -> 峰值 8.8 -> 落点 5.7)
                $x = $lane1X;
                $j = self::jumpArc($z, -34.0, -41.5, 1.1, 5.7, 5.2);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -55.0) {
                $y = 5.7;
                $w = self::smoothStep(-50.0, -55.0, $z);
                $x = $lane1X * (1.0 - $w) + $islandX * $w;
                if ($z <= -46.4 && $z >= -49.6) {
                    $y += sin(((-46.4 - $z) / 3.2) * M_PI) * 1.8;
                    $forceJump = true;
                }
            } elseif ($z > -58.8) {
                $x = $islandX;
                $j = self::jumpArc($z, -55.0, -58.8, 5.7, 5.65, 1.8);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -65.2) {
                $x = $islandX;
                $y = 5.65;
            } elseif ($z > -69.8) {
                $mvX = sin($t * 1.5) * 3.5 + $movOff;
                $w = self::smoothStep(-65.2, -69.8, $z);
                $x = $islandX * (1.0 - $w) + $mvX * $w;
                $j = self::jumpArc($z, -65.2, -69.8, 5.65, 5.8, 1.9);
                $y = $j['y']; $forceJump = true;
            } elseif ($z > -76.2) {
                $x = sin($t * 1.5) * 3.5 + $movOff;
                $y = 5.8;
            } elseif ($z > -80.8) {
                $x1 = sin($t * 1.5) * 3.5 + $movOff;
                $w = self::smoothStep(-76.2, -80.8, $z);
                $x = $x1 * (1.0 - $w) + $finX * $w;
                $j = self::jumpArc($z, -76.2, -80.8, 5.8, 6.1, 1.7);
                $y = $j['y']; $forceJump = true;
            } else {
                // cp_s2 & 终段直道：从两个星核弹柱 (±3.0, -104) 中间穿过直奔终点
                $y = ($z > -90.0) ? 6.1 : 6.2;
                $x = $finX;
            }
            return ['x' => $x, 'y' => $y, 'force_jump' => $forceJump];
        }

        // 默认赛道：sky_dash (云端竞速赛) — 全段光滑连续无跳变
        $midPassX = $laneOff * 0.65;
        $slalomOutX = $laneSign * 3.1;
        $arenaX = max(-4.5, min(4.5, $laneSign * 2.2 + $laneOff * 0.7));
        $cpX = max(-3.8, min(3.8, $laneSign * 1.5));
        $bridgeX = max(-0.85, min(0.85, $laneOff * 0.65));
        $padTarget = ($laneSign < 0 && abs($laneOff) > 0.45) ? -3.8 : (($laneSign > 0 && abs($laneOff) > 0.45) ? 3.8 : 0.0);

        $x = $startX * (1.0 - self::smoothStep(0.0, -7.0, $z)) + ($laneSign * 1.2) * self::smoothStep(0.0, -7.0, $z);
        $y = 0.6;
        if ($z > -5.0) {
            $y = 0.6;
        } elseif ($z > -27.0) {
            $y = 0.5;
            // 蛇形绕开 (-3.2,-18), (3.2,-18), (0,-23) 三个弹力柱，绝不穿模
            if ($z <= -13.0 && $z > -20.0) {
                $w = self::smoothStep(-13.0, -17.5, $z);
                $x = ($laneSign * 1.2) * (1.0 - $w) + $midPassX * $w;
            } elseif ($z <= -20.0) {
                $w = self::smoothStep(-20.0, -23.0, $z);
                $x = $midPassX * (1.0 - $w) + $slalomOutX * $w;
            }
            $x = max(-4.8, min(4.8, $x));
        } elseif ($z > -29.2) {
            $w = self::smoothStep(-27.0, -29.2, $z);
            $x = $slalomOutX * (1.0 - $w) + $arenaX * $w;
            $j = self::jumpArc($z, -27.0, -29.2, 0.5, 0.8, 1.4);
            $y = $j['y']; $forceJump = true;
        } elseif ($z > -47.0) {
            $y = 0.8;
            $x = $arenaX;
            // 跳过 z=-35 与 z=-42 两根旋转横杆
            if ($z <= -33.4 && $z >= -36.6) {
                $y += sin(((-33.4 - $z) / 3.2) * M_PI) * 1.9;
                $forceJump = true;
            } elseif ($z <= -40.4 && $z >= -43.6) {
                $y += sin(((-40.4 - $z) / 3.2) * M_PI) * 1.9;
                $forceJump = true;
            }
        } elseif ($z > -49.0) {
            $w = self::smoothStep(-47.0, -49.0, $z);
            $x = $arenaX * (1.0 - $w) + $cpX * $w;
            $j = self::jumpArc($z, -47.0, -49.0, 0.8, 1.1, 1.3);
            $y = $j['y']; $forceJump = true;
        } elseif ($z > -55.5) {
            // 中段检查台平滑汇聚进中路高速窄桥
            $y = 1.1;
            $w = self::smoothStep(-49.0, -55.5, $z);
            $x = $cpX * (1.0 - $w) + $bridgeX * $w;
        } elseif ($z > -76.0) {
            // 严格沿中路高速窄桥奔跑（绝不悬空）
            $y = 1.2;
            $x = $bridgeX;
        } elseif ($z > -77.5) {
            $x = $bridgeX;
            $j = self::jumpArc($z, -76.0, -77.5, 1.2, 1.5, 1.2);
            $y = $j['y']; $forceJump = true;
        } elseif ($z > -84.0) {
            // 平滑对准 3 个弹跳菇 (-3.8, 0, +3.8)
            $w = self::smoothStep(-77.5, -83.5, $z);
            $x = $bridgeX * (1.0 - $w) + $padTarget * $w;
            $y = ($z < -82.8) ? 2.0 : 1.5;
        } elseif ($z > -90.6) {
            // 弹跳菇真实高空抛物线弧线 (y=2.0 -> 峰值 9.6 -> 落到终点大道 y=6.8)
            $x = $padTarget;
            $j = self::jumpArc($z, -84.0, -90.6, 2.0, 6.8, 5.2);
            $y = $j['y']; $forceJump = true;
        } else {
            // 终段冲刺大道，向中路收敛冲过巅峰终点拱门（避开 ±5.5 终点柱）
            $w = self::smoothStep(-90.6, -98.0, $z);
            $x = $padTarget * (1.0 - $w) + max(-2.4, min(2.4, $laneOff * 1.4)) * $w;
            $y = 6.8;
        }

        return ['x' => $x, 'y' => $y, 'force_jump' => $forceJump];
    }

    private static function baseConfig(string $sky, string $trackId, float $goalZ): array
    {
        return [
            'version' => 3,
            'mode' => '3d',
            'isRanked' => true,
            'trackId' => $trackId,
            'goalZ' => $goalZ,
            'startZ' => 0,
            'multiplayer' => ['enabled' => true, 'enableChat' => false, 'maxPlayers' => 5],
            'world' => [
                'skyColor' => $sky,
                'fogColor' => $sky,
                'fogDensity' => 0.0042,
                'ambientColor' => '#eef6ff',
                'ambientIntensity' => 0.92,
                'sunColor' => '#fff9ed',
                'sunIntensity' => 1.22,
                'gravity' => -24,
                'fallResetY' => -14,
            ],
            'camera' => [
                'mode' => 'third_person',
                'allowSwitch' => true,
                'distance' => 9.8,
                'height' => 4.6,
                'fov' => 62,
            ],
            'avatar' => [
                'usePlayerAvatar' => true,
                'speed' => 9.4,
                'jumpForce' => 11.8,
                'rollBoost' => 16.5,
                'scale' => 1.0,
                'defaultColors' => default_avatar(),
            ],
            'triggers' => [],
            'script' => '',
        ];
    }

    private static function skyDash(): array
    {
        $scene = self::baseConfig('#c9e4ff', 'sky_dash', -112.0);
        $scene['objects'] = [
            // 起跑宽台（容纳 5 人并排起跑）
            ['id' => 'start_pad', 'name' => '起跑区', 'type' => 'spawn', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [14, 1.2, 10], 'color' => '#ffffff', 'collider' => true],
            ['id' => 'gate_l', 'name' => '发令柱左', 'type' => 'cylinder', 'position' => [-6.2, 2.8, -4.5], 'rotation' => [0, 0, 0], 'scale' => [0.7, 4.6, 0.7], 'color' => '#1873d3', 'collider' => true],
            ['id' => 'gate_r', 'name' => '发令柱右', 'type' => 'cylinder', 'position' => [6.2, 2.8, -4.5], 'rotation' => [0, 0, 0], 'scale' => [0.7, 4.6, 0.7], 'color' => '#1873d3', 'collider' => true],
            ['id' => 'gate_top', 'name' => '发令横梁', 'type' => 'box', 'position' => [0, 5.2, -4.5], 'rotation' => [0, 0, 0], 'scale' => [13.4, 0.8, 0.9], 'color' => '#f5b301', 'collider' => false],
            // 第1段：加速直道 + 糖果柱阵
            ['id' => 'lane_1', 'name' => '加速冲刺道', 'type' => 'box', 'position' => [0, 0, -16], 'rotation' => [0, 0, 0], 'scale' => [12, 1.0, 22], 'color' => '#e3eefb', 'collider' => true],
            ['id' => 'boost_1', 'name' => '加速带 1', 'type' => 'boost', 'position' => [0, 0.56, -11], 'rotation' => [0, 0, 0], 'scale' => [5.4, 0.16, 4.2], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 17]],
            ['id' => 'bump_1', 'name' => '弹力柱 A', 'type' => 'bumper', 'position' => [-3.2, 1.4, -18], 'rotation' => [0, 0, 0], 'scale' => [1.8, 1.8, 1.8], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 14]],
            ['id' => 'bump_2', 'name' => '弹力柱 B', 'type' => 'bumper', 'position' => [3.2, 1.4, -18], 'rotation' => [0, 0, 0], 'scale' => [1.8, 1.8, 1.8], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 14]],
            ['id' => 'bump_3', 'name' => '弹力柱 C', 'type' => 'bumper', 'position' => [0, 1.4, -23], 'rotation' => [0, 0, 0], 'scale' => [2.0, 1.8, 2.0], 'color' => '#f5b301', 'collider' => true, 'props' => ['knockback' => 14]],
            // 第2段：双旋转横杆广场
            ['id' => 'arena_1', 'name' => '旋杆赛台', 'type' => 'box', 'position' => [0, 0.3, -38], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 18], 'color' => '#d2e6fc', 'collider' => true],
            ['id' => 'spin_1', 'name' => '旋转横杆 1', 'type' => 'spinner', 'position' => [0, 1.65, -35], 'rotation' => [0, 0, 0], 'scale' => [11.5, 0.65, 0.65], 'color' => '#f5b301', 'collider' => false, 'props' => ['speed' => 1.75, 'knockback' => 15]],
            ['id' => 'spin_2', 'name' => '旋转横杆 2', 'type' => 'spinner', 'position' => [0, 1.65, -42], 'rotation' => [0, 1.5, 0], 'scale' => [11.5, 0.65, 0.65], 'color' => '#e04f3e', 'collider' => false, 'props' => ['speed' => -1.9, 'knockback' => 15]],
            // 中段检查点
            ['id' => 'cp_mid', 'name' => '中段检查台', 'type' => 'checkpoint', 'position' => [0, 0.6, -52], 'rotation' => [0, 0, 0], 'scale' => [12, 1.0, 6.5], 'color' => '#0f7661', 'collider' => true],
            // 第3段：三路浮桥（中路快但窄，两侧稳但动）
            ['id' => 'bridge_c', 'name' => '中路高速窄桥', 'type' => 'box', 'position' => [0, 0.8, -66], 'rotation' => [0, 0, 0], 'scale' => [2.8, 0.8, 20], 'color' => '#1873d3', 'collider' => true],
            ['id' => 'boost_mid', 'name' => '中路加速带', 'type' => 'boost', 'position' => [0, 1.28, -64], 'rotation' => [0, 0, 0], 'scale' => [2.4, 0.16, 4.5], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 18]],
            ['id' => 'bridge_l', 'name' => '左路移动浮台', 'type' => 'moving', 'position' => [-5.4, 0.8, -61], 'rotation' => [0, 0, 0], 'scale' => [4.0, 0.8, 7.5], 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'z', 'range' => 3.6, 'speed' => 1.5]],
            ['id' => 'bridge_r', 'name' => '右路移动浮台', 'type' => 'moving', 'position' => [5.4, 0.8, -70], 'rotation' => [0, 0, 0], 'scale' => [4.0, 0.8, 7.5], 'color' => '#6750a4', 'collider' => true, 'props' => ['axis' => 'z', 'range' => 3.6, 'speed' => -1.5]],
            // 第4段：弹跳菇跃升台
            ['id' => 'pad_pre', 'name' => '跃升起跳台', 'type' => 'checkpoint', 'position' => [0, 1.0, -81], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 8], 'color' => '#2b86e6', 'collider' => true],
            ['id' => 'bounce_l', 'name' => '弹跳菇左', 'type' => 'bounce', 'position' => [-3.8, 1.7, -84.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 0.6, 3.2], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 18.5]],
            ['id' => 'bounce_c', 'name' => '弹跳菇中', 'type' => 'bounce', 'position' => [0, 1.7, -84.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 0.6, 3.2], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 18.5]],
            ['id' => 'bounce_r', 'name' => '弹跳菇右', 'type' => 'bounce', 'position' => [3.8, 1.7, -84.5], 'rotation' => [0, 0, 0], 'scale' => [3.2, 0.6, 3.2], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 18.5]],
            // 终段冲刺坡与巅峰冲线拱门
            ['id' => 'final_deck', 'name' => '巅峰冲刺大道', 'type' => 'box', 'position' => [0, 6.2, -102], 'rotation' => [0, 0, 0], 'scale' => [14, 1.2, 24], 'color' => '#ffffff', 'collider' => true],
            ['id' => 'boost_fin', 'name' => '冲线加速带', 'type' => 'boost', 'position' => [0, 6.88, -98], 'rotation' => [0, 0, 0], 'scale' => [7.0, 0.16, 4.8], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 18]],
            ['id' => 'fin_l', 'name' => '终点柱左', 'type' => 'cylinder', 'position' => [-5.5, 9.5, -112], 'rotation' => [0, 0, 0], 'scale' => [0.9, 5.4, 0.9], 'color' => '#f5b301', 'collider' => true],
            ['id' => 'fin_r', 'name' => '终点柱右', 'type' => 'cylinder', 'position' => [5.5, 9.5, -112], 'rotation' => [0, 0, 0], 'scale' => [0.9, 5.4, 0.9], 'color' => '#f5b301', 'collider' => true],
            ['id' => 'fin_top', 'name' => '巅峰冠门', 'type' => 'box', 'position' => [0, 12.2, -112], 'rotation' => [0, 0, 0], 'scale' => [12.4, 1.0, 1.0], 'color' => '#1873d3', 'collider' => false],
            ['id' => 'goal_ranked', 'name' => '巅峰终点线', 'type' => 'goal', 'position' => [0, 8.6, -112], 'rotation' => [0, 0, 0], 'scale' => [10.4, 3.8, 1.4], 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 0]],
        ];
        return $scene;
    }

    private static function spinGauntlet(): array
    {
        $scene = self::baseConfig('#ffe9c9', 'spin_gauntlet', -114.0);
        $scene['objects'] = [
            ['id' => 'start_pad', 'name' => '起跑区', 'type' => 'spawn', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [14, 1.2, 10], 'color' => '#fff9ef', 'collider' => true],
            ['id' => 'sg_1', 'name' => '旋风大舞台 1', 'type' => 'box', 'position' => [0, 0, -19], 'rotation' => [0, 0, 0], 'scale' => [14, 1.0, 26], 'color' => '#ffdfa8', 'collider' => true],
            ['id' => 'sp_a', 'name' => '大旋风 1', 'type' => 'spinner', 'position' => [0, 1.35, -13], 'rotation' => [0, 0, 0], 'scale' => [12.5, 0.65, 0.7], 'color' => '#b84a27', 'collider' => false, 'props' => ['speed' => 1.9, 'knockback' => 16]],
            ['id' => 'sp_b', 'name' => '大旋风 2', 'type' => 'spinner', 'position' => [0, 1.35, -24], 'rotation' => [0, 1.2, 0], 'scale' => [12.5, 0.65, 0.7], 'color' => '#1873d3', 'collider' => false, 'props' => ['speed' => -2.1, 'knockback' => 16]],
            ['id' => 'cp_1', 'name' => '检查台 1', 'type' => 'checkpoint', 'position' => [0, 0.4, -37], 'rotation' => [0, 0, 0], 'scale' => [12, 1.0, 8], 'color' => '#0f7661', 'collider' => true],
            // 交替横移踏板阵
            ['id' => 'mv_1', 'name' => '摆动桥 1', 'type' => 'moving', 'position' => [0, 0.8, -48], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.8, 5.6], 'color' => '#e08e00', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 4.2, 'speed' => 1.6]],
            ['id' => 'mv_2', 'name' => '摆动桥 2', 'type' => 'moving', 'position' => [0, 1.2, -57], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.8, 5.6], 'color' => '#b84a27', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 4.2, 'speed' => -1.7]],
            ['id' => 'mv_3', 'name' => '摆动桥 3', 'type' => 'moving', 'position' => [0, 1.6, -66], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.8, 5.6], 'color' => '#e08e00', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 4.2, 'speed' => 1.8]],
            ['id' => 'cp_2', 'name' => '检查台 2', 'type' => 'checkpoint', 'position' => [0, 1.8, -76], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 9], 'color' => '#0f7661', 'collider' => true],
            // 弹球走廊 + 终点
            ['id' => 'sg_fin', 'name' => '终极弹球道', 'type' => 'box', 'position' => [0, 1.8, -98], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 34], 'color' => '#ffffff', 'collider' => true],
            ['id' => 'bp_1', 'name' => '弹力鼓 1', 'type' => 'bumper', 'position' => [-3.4, 3.1, -88], 'rotation' => [0, 0, 0], 'scale' => [2.2, 2.0, 2.2], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 15]],
            ['id' => 'bp_2', 'name' => '弹力鼓 2', 'type' => 'bumper', 'position' => [3.4, 3.1, -88], 'rotation' => [0, 0, 0], 'scale' => [2.2, 2.0, 2.2], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 15]],
            ['id' => 'sp_fin', 'name' => '终段高速杆', 'type' => 'spinner', 'position' => [0, 3.1, -99], 'rotation' => [0, 0, 0], 'scale' => [12.0, 0.65, 0.65], 'color' => '#e04f3e', 'collider' => false, 'props' => ['speed' => 2.2, 'knockback' => 16]],
            ['id' => 'boost_sg', 'name' => '冲线加速带', 'type' => 'boost', 'position' => [0, 2.38, -106], 'rotation' => [0, 0, 0], 'scale' => [6.5, 0.16, 4.5], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 18]],
            ['id' => 'goal_ranked', 'name' => '巅峰终点线', 'type' => 'goal', 'position' => [0, 4.2, -114], 'rotation' => [0, 0, 0], 'scale' => [10.4, 3.8, 1.4], 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 0]],
        ];
        return $scene;
    }

    private static function starCircuit(): array
    {
        $scene = self::baseConfig('#dfd6ff', 'star_circuit', -116.0);
        $scene['objects'] = [
            ['id' => 'start_pad', 'name' => '星环起点', 'type' => 'spawn', 'position' => [0, 0, 0], 'rotation' => [0, 0, 0], 'scale' => [14, 1.2, 10], 'color' => '#f6f2ff', 'collider' => true],
            ['id' => 'st_1', 'name' => '星轨直道', 'type' => 'box', 'position' => [0, 0, -18], 'rotation' => [0, 0, 0], 'scale' => [11, 1.0, 24], 'color' => '#e5dcfa', 'collider' => true],
            ['id' => 'boost_s1', 'name' => '光速带 1', 'type' => 'boost', 'position' => [0, 0.56, -12], 'rotation' => [0, 0, 0], 'scale' => [5.6, 0.16, 5.0], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 18]],
            ['id' => 'haz_s1', 'name' => '脉冲激光 1', 'type' => 'hazard', 'position' => [0, 0.78, -22], 'rotation' => [0, 0, 0], 'scale' => [10.6, 0.45, 1.1], 'color' => '#d93829', 'collider' => false],
            ['id' => 'b_s1', 'name' => '星云弹跳台', 'type' => 'bounce', 'position' => [0, 0.8, -33], 'rotation' => [0, 0, 0], 'scale' => [8.0, 0.6, 4.2], 'color' => '#1fa36b', 'collider' => true, 'props' => ['power' => 17.5]],
            ['id' => 'cp_s1', 'name' => '星环高台', 'type' => 'checkpoint', 'position' => [0, 5.2, -48], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 14], 'color' => '#6750a4', 'collider' => true],
            ['id' => 'spin_s1', 'name' => '星环扫杆', 'type' => 'spinner', 'position' => [0, 6.5, -48], 'rotation' => [0, 0, 0], 'scale' => [11.6, 0.65, 0.65], 'color' => '#f5b301', 'collider' => false, 'props' => ['speed' => 1.85, 'knockback' => 15]],
            // 阶梯飞跃
            ['id' => 'step_l', 'name' => '左星岛', 'type' => 'box', 'position' => [-4.2, 5.2, -62], 'rotation' => [0, 0, 0], 'scale' => [5.0, 0.9, 6.5], 'color' => '#7c5cbf', 'collider' => true],
            ['id' => 'step_r', 'name' => '右星岛', 'type' => 'box', 'position' => [4.2, 5.2, -62], 'rotation' => [0, 0, 0], 'scale' => [5.0, 0.9, 6.5], 'color' => '#7c5cbf', 'collider' => true],
            ['id' => 'mov_s1', 'name' => '星际摆渡', 'type' => 'moving', 'position' => [0, 5.4, -73], 'rotation' => [0, 0, 0], 'scale' => [6.5, 0.8, 6.5], 'color' => '#1873d3', 'collider' => true, 'props' => ['axis' => 'x', 'range' => 3.5, 'speed' => 1.5]],
            ['id' => 'cp_s2', 'name' => '终盘检查点', 'type' => 'checkpoint', 'position' => [0, 5.6, -85], 'rotation' => [0, 0, 0], 'scale' => [13, 1.0, 9], 'color' => '#0f7661', 'collider' => true],
            ['id' => 'fin_s', 'name' => '巅峰星环大道', 'type' => 'box', 'position' => [0, 5.6, -104], 'rotation' => [0, 0, 0], 'scale' => [13, 1.2, 28], 'color' => '#ffffff', 'collider' => true],
            ['id' => 'boost_s2', 'name' => '终极光速带', 'type' => 'boost', 'position' => [0, 6.28, -96], 'rotation' => [0, 0, 0], 'scale' => [6.6, 0.16, 5.2], 'color' => '#00b4d8', 'collider' => false, 'props' => ['power' => 19]],
            ['id' => 'bp_s1', 'name' => '星核弹柱左', 'type' => 'bumper', 'position' => [-3.0, 7.0, -104], 'rotation' => [0, 0, 0], 'scale' => [2.0, 2.0, 2.0], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 14]],
            ['id' => 'bp_s2', 'name' => '星核弹柱右', 'type' => 'bumper', 'position' => [3.0, 7.0, -104], 'rotation' => [0, 0, 0], 'scale' => [2.0, 2.0, 2.0], 'color' => '#ff5c8a', 'collider' => true, 'props' => ['knockback' => 14]],
            ['id' => 'goal_ranked', 'name' => '星环终点门', 'type' => 'goal', 'position' => [0, 8.0, -116], 'rotation' => [0, 0, 0], 'scale' => [10.4, 3.8, 1.4], 'color' => '#f5b301', 'collider' => false, 'props' => ['bonus' => 0]],
        ];
        return $scene;
    }
}
