# ZenGames

基于 **PHP 8.2 + PDO SQLite + Material 3 Expressive (M3E Tonal) + Three.js 本地化打包 + Canvas 2D 引擎 + ZenlC 统一登录** 构建的 2D/3D 游戏创作与游玩平台，配套 **Flutter 手机/平板多端客户端**（统一 `logo.jpg` 图标）。

## 核心功能

- **游戏大厅 (`/`)**：平铺展示全部已上架游戏，支持搜索栏、排序（最热门 / 最新上架 / 精选推荐 / 最多点赞）、维度筛选（3D / 2D）与多分类检索。
- **游玩界面 (`/play/{slug}`)**：支持 3D（Three.js）与 2D 物理运行态，统一可定制角色 **ZenAvatar**（默认第三人称跟随，支持第一人称 / 俯视 / 2D 横版切换）、移动端与平板虚拟触控手柄、点赞、评论与云端排行榜。
- **开发者工坊与可视化编辑器 (`/studio`、`/studio/{id}`) — 重点模块**：
  - 3D 视口（Three.js + OrbitControls + TransformControls 移动/旋转/缩放 Gizmo + 网格吸附 + `.glb` 3D 模型上传导入）
  - 2D 可视化舞台（拖拽移动、角落缩放、画布平移缩放、网格对齐）
  - 一键实时试玩（编辑器内直接试玩运行）与一键截封面
  - 统一角色与镜头配置、可视化事件触发器 + CSP 严格兼容的 **ZenScript** 安全脚本
  - **开发者专属云数据库（ZenDB）**：按游戏独立隔离的 KV 键值存储、结构化 JSON 集合表、云端排行榜、配额统计与 `zgk_` API Key
  - **`.zip` 游戏包导出与导入**：完整打包 `manifest.json`、`scene.json`、`db_seed.json` 与 `assets/`
- **审核与管理后台 (`/admin`)**：审核队列（支持管理员预览试玩后批准上架或驳回并经 ZenlC 推送站内通知）、精选/上下架/删除管理、用户角色与封禁管理、开发者云数据库配额监控与操作审计日志。
- **Flutter 手机/平板客户端 (`flutter_app/`)**：手机底部 `NavigationBar` + 平板侧边 `NavigationRail` 自适应布局，Android & iOS 统一使用 `logo.jpg` 生成启动图标，并附 `.github/workflows/flutter-build.yml` 自动打包 APK 与未签名 IPA。

## 本机运行

```bash
cp .env.example .env
php -S 127.0.0.1:8760 -t public public/router.php
```

访问 `http://127.0.0.1:8760`。

## Flutter 客户端构建

```bash
cd flutter_app
flutter pub get
flutter analyze
flutter build apk --release --dart-define=ZENGAMES_BASE_URL=https://zenlc.cn:760
```
