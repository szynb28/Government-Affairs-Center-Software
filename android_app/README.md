# 原生 Android 项目（可直接用 Android Studio 打开）

该目录为一个无需 Flutter 的原生 Android 项目，已包含基本的 Gradle 与清单配置。

## 打开步骤
1. 启动 Android Studio
2. 点击 Open，选择目录：`android_app`
3. 等待 Gradle 同步完成（首次可能需要联网）
4. 选择设备，点击运行 ▶

## 说明
- 已开启网络权限与明文 HTTP 访问（Android 9+）
- 主题为 Material3，无 ActionBar
- 首页位于 `app/src/main/java/com/example/govapp/MainActivity.java`

后续如需对接后端接口，可在此项目基础上继续扩展页面与网络层。

## 功能对齐（网页版）
- App 内提供「网页版」入口，会打开 WebView 加载 `https://zhengwu.gkcts.online/index.php`，用于直接覆盖网页端全部功能。
- API 接口地址在 `app/src/main/java/com/example/govapp/ApiConfig.java` 中配置：
  - BASE_URL：`https://.../api.php`
  - WEB_URL：`https://.../index.php`

## 自动更新
- App 启动会调用 `api.php?action=check_update&version_code=当前版本号` 检查更新。
- 服务器端需要提供 `update.json`（放在与 api.php 同目录），并把 apk 上传到 `apk_url` 指向的地址。
- Android 出于安全限制，更新下载后会弹出系统安装确认（无法完全静默安装）。

## 路径注意（Windows）
- Android 构建在 Windows 上对项目路径有 ASCII 字符要求，路径中含中文/空格可能导致构建失败（错误提示含 `b.android.com/95744`）。
- 已在 [gradle.properties](./gradle.properties) 中加入 `android.overridePathCheck=true` 以关闭该检查，便于直接构建。
- 推荐做法：将项目移动到不含中文的路径，如 `D:\GovAndroidApp`，再用 Android Studio 打开以获得最佳兼容性。
