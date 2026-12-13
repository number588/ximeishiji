<!--
版权所有 (c) amulet365
联系邮箱：706306221@qq.com
未经授权，不得复制、传播或用于商业用途。
-->

# 推送到 GitHub 操作指引

目标仓库：`https://github.com/number588/ximeishiji`

## 当前状态（已完成）

本地 Git 仓库已经准备好，你只需要执行最后一步推送：

- 分支：`main`
- 已提交：2 个 commit（245 个文件）
- 远程地址：`origin` → `https://github.com/number588/ximeishiji.git`
- 敏感文件已排除（数据库密码、密钥、收款码、备份、安装锁）

## 第一步：配置 GitHub 身份认证

Git 推送需要 GitHub 账号认证。推荐用 **Personal Access Token（个人访问令牌）**，不用输密码：

1. 打开 GitHub → 右上角头像 → **Settings** → **Developer settings** → **Personal access tokens** → **Tokens (classic)**。
2. 点 **Generate new token (classic)**：
   - Note 随便填，如 `ximeishiji-upload`；
   - Expiration 选 90 days 或 No expiration；
   - 勾选 **`repo`**（完整仓库权限，这是推送必需的）；
   - 拉到底点 **Generate token**，**立即复制**那串令牌（只显示一次）。

## 第二步：执行推送

在 Git Bash（或 PowerShell / CMD）里执行：

```bash
cd "C:\Users\eason\WorkBuddy\西美市集-V2.0.1-用户安装版\西美市集-V2.0.1"
git push -u origin main
```

弹出登录提示时：
- Username：填 `number588`
- Password：**粘贴刚才的 Token**（不是 GitHub 登录密码）

## 如果仓库里已有文件（README / LICENSE 等）

GitHub 建仓库时如果勾选了初始化 README，第一次推送会被拒绝。这时执行：

```bash
git pull origin main --allow-unrelated-histories
```

如果弹出合并冲突编辑器，直接保存退出即可；然后再执行：

```bash
git push -u origin main
```

## 推送后验证

打开 `https://github.com/number588/ximeishiji` 刷新，应能看到全部文件。确认：

- 根目录有 `index.php`、`admin/`、`user/`、`install/` 等；
- **没有** `linkglobal/configs/db.config.php`（应只有 `db.config.example.php`）；
- **没有** `storage/backups/`、`.pem` 密钥、收款码图片。

## 后续更新代码

以后改完代码，只需三步：

```bash
git add -A
git commit -m "说明这次改了什么"
git push
```

## 已排除的敏感文件（重要）

以下文件被 `.gitignore` 排除，**不会**传到 GitHub，运营时在本机生成：

| 文件 / 目录 | 说明 |
| --- | --- |
| `linkglobal/configs/db.config.php` | 数据库账号密码，由 `/install/` 安装向导生成；仓库只留 `db.config.example.php` 模板 |
| `storage/*`（备份、日志、缓存） | 运行时数据，含用户信息和订单 |
| `pay/keys/*.pem` 等 | 微信 / 支付宝支付私钥 |
| `pay/qr/*.png` 等 | 收银台收款码图片 |
| `install/installed.lock` | 安装锁，重装时才需要删除 |

## 两点提醒

1. **仓库可见性**：程序含商业授权逻辑，建议把仓库设为 **Private**（Settings → 拉到底 Danger Zone → Change visibility），只分享给需要的人。
2. **版本差异**：你指定的这份目录是旧副本（245 个文件），不含 README、5 份官网内容文档、微信收款码配置说明等。如果需要把这些文档一起上传，把它们复制进本目录后重新执行 `git add -A && git commit -m "补充文档" && git push` 即可。
