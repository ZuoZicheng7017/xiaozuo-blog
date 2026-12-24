---
title: 前后端环境搭建
date: 2026-11-30 13:18
cat: 教程
tags: 环境, JDK, Maven, IDEA, MySQL, Node, Nacos
lead: 一台 Windows 从零搭一套前后端开发环境：IDEA、JDK 17、Maven、MySQL、Navicat、VS Code、Git、Node.js、Nacos，按安装顺序一步一步来，每一步都配了截图。
series: 从环境到上线
series_no: 1
read: 24
---

> 安装包或者文件都保存在「123 云盘」中。

## IDEA 安装

访问 IDEA 官网 [https://www.jetbrains.com/idea/download/](https://www.jetbrains.com/idea/download/) 下载对应版本的 IDEA，教程为 2025.1.2 版本。

下载完开始安装，步骤如下：

1. 双击 .exe 安装包开始安装 IDEA；
2. 自定义 IDEA 的安装路径，点击 **下一步** 按钮；
3. **勾选创建桌面快捷方式**，点击 **下一步** 按钮；
4. 点击 **安装** 按钮；
5. 等待安装成功；
6. 安装完成后，先不要勾选运行 IDEA，直接点击完成，关闭弹窗。

![安装六步：双击安装包、自定义路径、创建桌面快捷方式、安装中、不要勾选运行](../assets/img/env-setup/01-idea-download.webp)

### 关于激活

原来这里是用脚本改安装目录、再填一串激活码的路子，这篇没有搬。公开贴激活码，搜索引擎一收录就离失效不远，读者照着做完弹「Key is invalid」，回头还是得自己解决；而且公司电脑上这么干，出了事算在自己头上。省事的做法是：

- **Community 版**：完全免费，写普通 Java、跑 Spring Boot 都够用；
- **Ultimate 版**：在校学生和教师用学校邮箱走教育认证，免费；
- **商业项目**：买授权，一般公司会给。

装完第一次打开，有几个引导页面，按默认走完即可。

## JDK 安装配置

**下载 JDK 17 版本**

JDK 17 甲骨文官网下载链接 [https://www.oracle.com/cn/java/technologies/downloads/#jdk17-windows](https://www.oracle.com/cn/java/technologies/downloads/#jdk17-windows)

我这里下载的是 17.0.8 版本（也可以在 123 云盘下载，已经上传文件）。

![Oracle JDK 17 下载页](../assets/img/env-setup/10-jdk-site.webp)

**安装 JDK**

双击运行 .exe 文件启动安装程序。

![运行 JDK 安装程序](../assets/img/env-setup/11-jdk-setup-run.webp)

选择下一步。

![JDK 安装向导](../assets/img/env-setup/12-jdk-next.webp)

然后注意查看 JDK 安装的地址，选择下一步。

![确认 JDK 安装路径](../assets/img/env-setup/13-jdk-path.webp)

完成安装直接关闭就行。

![安装完成](../assets/img/env-setup/14-jdk-finish.webp)

**查看 JDK 安装版本**

![JDK 安装目录](../assets/img/env-setup/15-jdk-dir.webp)

然后去 bin 文件夹中用 cmd 命令行的 `java -version` 指令查看 JDK 是否成功安装和版本信息。

![java -version 输出](../assets/img/env-setup/16-jdk-version.webp)

成功安装并且版本匹配。

**配置 JDK 环境变量**

打开 控制面板 → 编辑系统环境变量 → 选择系统属性 → 选择高级 → 选择环境变量。

![环境变量窗口](../assets/img/env-setup/17-env-entry.webp)

新增系统变量。

![新增系统变量](../assets/img/env-setup/18-new-var.webp)

命名 `JAVA_HOME`，并选择相应版本的安装目录，点击确定。

![JAVA_HOME 指向 JDK 根目录](../assets/img/env-setup/19-java-home.webp)

双击 path 系统变量，选择新增，新增环境变量 `%JAVA_HOME%\bin`，点击确定。

按住 win + R 输入 cmd，回车进入命令行模式，查看 JDK 版本。

![Path 加 bin 后再查版本](../assets/img/env-setup/20-path-bin.webp)

> `JAVA_HOME` 要指到 JDK 的**根目录**，不是 `bin`。指到 `...\jdk-17\bin`、Path 里再拼一次 `\bin`，就成了 `bin\bin`，怎么都不通。改完环境变量要**重新开一个 cmd**，已经开着的窗口拿的还是旧环境。

## MAVEN 安装配置

**下载 MAVEN**（已上传到 123 云盘）

以下载 3.6.1 版本为例。

打开网址 [https://maven.apache.org/](https://maven.apache.org/)，点击左侧下载，点击 Maven 3 archives。

![Maven 官网 archives 入口](../assets/img/env-setup/21-mvn-download.webp)

找到 3.6.1 版本，点击进去。

![选择 3.6.1 版本](../assets/img/env-setup/22-mvn-361.webp)

选择 binaries，这个是二进制的意思。

![binaries 目录](../assets/img/env-setup/23-mvn-binaries.webp)

选择 zip 格式下载。

![下载 bin.zip](../assets/img/env-setup/24-mvn-zip.webp)

**解压缩放到指定位置，配置环境**

解压到自己需要的位置。

![解压后的 Maven 目录](../assets/img/env-setup/25-mvn-unzip.webp)

配置本地仓库地址，修改 `conf/settings.xml` 中的 `<localRepository>` 为一个指定目录，如果不配置的话仓库会默认存放在 `${user.name}/.m2/repository` 文件夹中。

![修改 localRepository](../assets/img/env-setup/26-mvn-localrepo.webp)

接下来配置阿里云服务器地址，访问这个速度会快。同样在上边的文件中修改。

```xml
<mirror>
  <id>alimaven</id>
  <name>aliyun maven</name>
  <url>http://maven.aliyun.com/nexus/content/groups/public/</url>
  <mirrorOf>central</mirrorOf>
</mirror>
```

![mirrors 里加阿里云](../assets/img/env-setup/27-mvn-mirror.webp)

> 上面这个地址是旧版路径，现在还通，但会跳转一次。嫌慢可以换成 `https://maven.aliyun.com/repository/public`，其余写法不变。

**配置 MAVEN 环境变量**

打开 控制面板 → 编辑系统环境变量 → 选择系统属性 → 选择高级 → 选择环境变量。

新建一个系统变量，名称为 `MAVEN_HOME`，值为解压的 MAVEN 文件地址。

![MAVEN_HOME](../assets/img/env-setup/28-maven-home.webp)

然后在 path 新建一个变量 `%MAVEN_HOME%\bin`。

![Path 加 Maven 的 bin](../assets/img/env-setup/29-mvn-path.webp)

最后测试 MAVEN 是否配置成功。

![mvn -v 输出](../assets/img/env-setup/30-mvn-test.webp)

## IDEA 常用设置

**IDEA 设置智能提醒忽略大小写**

作用：输入关键字忽略大小写自动提示。

操作：File → Settings → Editor → General → Code Completion，在右侧配置界面把 Match case（匹配大小写）前面的 √ 去掉。

![取消 Match case](../assets/img/env-setup/31-set-matchcase.webp)

**IDEA 设置类头的文档注释信息**

作用：创建类时按照指定模板生成注释。

操作：File → Settings → Editor → File and Code Templates。

![File and Code Templates](../assets/img/env-setup/32-set-templates.webp)

```java
/**
 * @author 作者
 * @create ${YEAR}-${MONTH}-${DAY} ${TIME}
 */
```

**IDEA 设置鼠标滚轮调节字体大小**

作用：可以用鼠标调节字体的大小。

操作：File → Settings → Editor → General。

![滚轮调字号](../assets/img/env-setup/33-set-wheel.webp)

**IDEA 设置鼠标悬停提示方法注释**

作用：将鼠标放在方法或者变量上会弹出注释说明。

操作：Settings → Editor → General → Code Completion。

![悬停显示文档](../assets/img/env-setup/34-set-hover.webp)

**IDEA 给选中内容添加双引号**

作用：快速给选中内容添加双引号。

操作：Settings → Editor → General → Smart Keys。

![Smart Keys](../assets/img/env-setup/35-set-smartkeys.webp)

**IDEA 切换主题（配色方案）**

作用：切换自己喜欢的主题。

操作：File → Settings → Editor → Color Scheme → 右边下拉选择。

![Color Scheme](../assets/img/env-setup/36-set-scheme.webp)

**IDEA 项目默认编码**

作用：防止中文乱码。

操作：File → Settings → Editor → File Encodings。

![File Encodings 全部设为 UTF-8](../assets/img/env-setup/37-set-encoding.webp)

**IDEA 设置自动导包**

作用：在我们书写代码的时候自动帮我们导入并优化需要的包。

操作：File → Settings → General → Auto Import。

![Auto Import](../assets/img/env-setup/38-set-autoimport.webp)

**IDEA 内存使用量展示**

作用：开发过程中可以看到实时的内存使用量。

操作：IDEA 升级至 2020 版本系列后，设置方法为双击 shift 呼出【Search Everywhere】窗口，输入 `show memory indicator`。

**IDEA 设置多行显示标签页**

作用：当打开多个类时可以在标签中显示多行。

操作：File → Settings → Editor → General → Editor Tabs。

![Editor Tabs](../assets/img/env-setup/39-set-tabs.webp)

**IDEA 设置 Maven**

作用：使用本地的 Maven，不用 IDEA 自带的。

操作：File → Settings → Build, Execution, Deployment → Build Tools → Maven。

![指定本地 Maven](../assets/img/env-setup/40-set-maven.webp)

**IDEA 更改背景图片**

作用：更改编辑器为自己喜欢的背景图片。

操作：File → Settings → Appearance & Behavior → Appearance。

**IDEA 隐藏 .iml 和 .idea 文件**

作用：为了防止不必要的文件对项目进行干扰，从而隐藏这些文件。

操作：File → Settings → Editor → File Types → Ignore files and folders，输入 `*.iml` 和 `.idea`，以 `;` 结尾。

**IDEA 常用插件安装**

1. maven 依赖管理插件：Maven Helper；
2. 简化代码插件：Lombok；
3. 接口查找和调用插件：RestfulToolkitX；
4. 注释生成插件：Easy Javadoc；
5. 支持 Mybatis 插件：Free Mybatis Tool；
6. 查询执行 SQL 语句插件：Mybatis Log Free；
7. 快捷键提示插件：Key Promoter X；
8. 代码提示补全插件：AiXcoder Code Completer；
9. 显示代码缩略图插件：CodeGlance；
10. 彩虹括号插件：Rainbow Brackets；
11. 翻译插件：Translation；
12. 代码规范检查插件：Alibaba Java Coding Guidelines；
13. 进度条样式插件：Mario Progress Bar；
14. 后端智能代码插件：飞算（CalEx-JavaAI）。

## MySQL 数据库安装配置

**官网版本选择**

官网地址：[https://www.mysql.com/](https://www.mysql.com/)

提供了不同的版本：

1. 社区版本（MySQL Community Server）免费，但是 MySQL 不提供任何技术支持；
2. 商业版本（MySQL Enterprise Edition）收费，可以使用 30 天，官方会提供技术支持。

**下载（社区版本）**，已经上传 123 云盘。

下载地址：[https://dev.mysql.com/downloads/installer/](https://dev.mysql.com/downloads/installer/)

![MySQL Installer 下载页](../assets/img/env-setup/41-my-download.webp)

跳转页面会显示登录注册，不用管，直接点下图所示的位置就行。

![No thanks, just start my download](../assets/img/env-setup/42-my-nothanks.webp)

**开始安装**

下载完后开始安装，首先双击下载的安装包文件。

![MySQL 安装包](../assets/img/env-setup/43-my-exe.webp)

接下来根据提示进行安装。

![安装类型选择](../assets/img/env-setup/44-my-type.webp)

点击 Execute 开始安装。

![点击 Execute](../assets/img/env-setup/45-my-execute.webp)

这里需要等待下载完毕，点击 Next。

![组件安装完成，Show Details 可看细节](../assets/img/env-setup/46-my-wait.webp)

![进入产品配置](../assets/img/env-setup/47-my-next.webp)

端口号可以根据自己的需要进行修改，我这里 3306 就可以，所以没有更改。

![端口 3306](../assets/img/env-setup/48-my-port.webp)

我们选择新版身份验证方法。

![选择强密码加密](../assets/img/env-setup/49-my-auth.webp)

切记输入的 MySQL 中 root 用户的密码，一定要记住！

![设置 root 密码](../assets/img/env-setup/50-my-rootpwd.webp)

没有特殊需求，接着点击下一步。

![Windows Service 配置](../assets/img/env-setup/51-my-step.webp)

![服务器文件权限](../assets/img/env-setup/52-my-step2.webp)

![应用配置](../assets/img/env-setup/53-my-step3.webp)

最后点击 Finish，完成安装。

![配置应用完成](../assets/img/env-setup/54-my-finish.webp)

**配置 MySQL**

安装完成后还需要配置一下 MySQL 的环境变量，这样才可以在任何目录下都可以访问 MySQL。

右击此电脑，选择属性，找到「高级系统设置」选项，点击环境变量。接下来编辑变量的 Path，选择新建，将 MySQL 的安装目录下的 bin 目录添加到环境变量。

![把 MySQL 的 bin 加进 Path](../assets/img/env-setup/55-my-env.webp)

重开一个 cmd 验证：

```bash
mysql -V
mysql -uroot -p
```

第二条会提示输密码，进去看到 `mysql>` 提示符就成了。

## Navicat 安装

命令行能干活，但看表、改数据还是图形界面快。原文这里用的是 Premium 版加一个 dll 覆盖的路子，这篇同样没有搬——那属于绕过授权，装完看着能用，一升级就废。

现在的选择：

- **Navicat Premium Lite**：官方免费版，日常建表查数据够用，界面就是 Navicat 那个界面；
- **DBeaver 社区版**：开源免费，功能更全，首选项。

装完新建 MySQL 连接，四个参数：

```text
主机  127.0.0.1
端口  3306
用户  root
密码  安装时设的那个
```

点「测试连接」，通过就保存。连不上先看服务有没有起：`services.msc` 里找 `MySQL80`，状态应该是「正在运行」；没起就右键启动，起不来去看 `data` 目录下的 `.err` 日志。

## VS Code 编辑器安装配置

**下载**

VS Code 官网链接：[https://code.visualstudio.com/](https://code.visualstudio.com/)

点击 download 下载，安装包已经上传 123 云盘。

**安装**

双击打开安装程序。

![VS Code 安装包](../assets/img/env-setup/56-vsc-exe.webp)

这一步要全选，尤其注意添加到 PATH，然后点击下一步。

![附加任务全部勾选](../assets/img/env-setup/57-vsc-tasks.webp)

安装完成。

**中文包安装**

![安装 Chinese (Simplified) 扩展](../assets/img/env-setup/58-vsc-chinese.webp)

安装成功后，右下角跳出如下窗口：

![提示重启生效](../assets/img/env-setup/59-vsc-restart.webp)

点 Restart 重启后界面就是中文了。

**其他插件安装**

1. 浏览器打开文件——open in browser
2. 起本地服务——Live Server
3. 打开 UI 稿——Figma for VS Code
4. 编辑器主题——Material Theme
5. 预览 Markdown——Markdown Preview Enhanced
6. 快速打开 GitHub 仓库代码——GitHub Repositories
7. 注释代码颜色分类——Better Comments
8. 预览图片——Image preview
9. 错误提示——Error Lens
10. 单词拼写校验——Code Spell Checker
11. 生成代码图片——CodeSnap
12. 代码格式化——Prettier
13. 标签自动闭合——Auto Close Tag
14. 路径提示——Path Intellisense
15. TRAE AI 编码

Prettier 的格式化快捷键：`Shift + Alt + F` 格式化选中；`Ctrl + Shift + I` 或 `Ctrl + Shift + P` 后输入 Format Document 格式化整个文件。

## Gitee 版本管理安装配置

仓库官方地址：[https://gitee.com/](https://gitee.com/)

**安装可视化工具**（已经上传 123 云盘）

下载官方网址：[https://git-scm.com/downloads/win](https://git-scm.com/downloads/win)

双击运行。

![Git for Windows 安装包](../assets/img/env-setup/60-git-exe.webp)

傻瓜式安装，一直 next 直至安装完成就行。

**配置仓库**

安装目录运行 Git Bash Here，然后在打开的终端运行：

```bash
# 设置用户名，随便起
git config --global user.name "自己的用户名"

# 设置邮箱
git config --global user.email "自己的邮箱"

# 查看是否配置成功
git config --list --global
```

有输出配置信息就是成功了。

**本地和远程仓库链接**

生成密钥（如果当前没有生成）：

```bash
ssh-keygen -t ed25519 -C "your_email@example.com"
```

按提示操作，默认会将密钥保存在 `C:\Users\用户名\.ssh\id_ed25519`（Windows）。

添加公钥到 Gitee：复制生成的公钥，登录 Gitee → 右上角头像 → 设置 → SSH 公钥 → 粘贴保存。

测试连接：

```bash
ssh -T git@gitee.com
```

看到 `Welcome to Gitee, YourName!` 表示成功。

克隆远程仓库代码到本地（使用 SSH）：

```bash
git clone git@gitee.com:your_name/repo_name.git
```

验证关联：

```bash
git remote -v
```

拉取代码：

```bash
git pull origin main
```

修改及推送代码：

```bash
git add .
git commit -m "Your commit message"
git push origin main   # 首次推送可用 git push -u origin main
```

## Node JS 安装配置

**下载安装**（已上传 123 云盘）

官网网址：[https://nodejs.org/en/](https://nodejs.org/en/)

运行安装包，自定义默认安装就行。

![Node.js 安装包](../assets/img/env-setup/61-node-exe.webp)

安装完后在安装路径新建两个文件夹 `node_cache` 和 `node_global`。

**配置环境**

右键此电脑 → 属性 → 高级系统设置 → 高级 → 环境变量。

新建 `NODE_HOME`，变量值为 Node 安装路径。

![系统变量里新增 NODE_HOME](../assets/img/env-setup/62-node-home.webp)

然后在系统变量的 Path 中添加三项：

```text
%NODE_HOME%
%NODE_HOME%\node_global
%NODE_HOME%\node_cache
```

![Path 里的三项](../assets/img/env-setup/63-node-path.webp)

然后把用户 Path 变量里的 npm 改为刚才创建的 `node_global` 路径。改前的路径是：

```text
C:\Users\Z\AppData\Roaming\npm
```

![用户 Path 里的 npm](../assets/img/env-setup/64-node-userpath.webp)

查看是否安装并且配置成功。

![node 与 npm 版本](../assets/img/env-setup/65-node-check.webp)

**cmd 运行**

```bash
npm config set prefix "C:\Program Files\nodejs\node_global"
npm config set cache "C:\Program Files\nodejs\node_cache"
npm config set registry https://registry.npmmirror.com
npm config get registry
```

最后一条能打印出 `https://registry.npmmirror.com/` 就对了。

> 原文这里另外列了 `registry.npm.taobao.org` 和 `registry.npmjs.org` 两个地址。淘宝那个域名 2022 年就停了，换了会卡在 `ETIMEDOUT`；npmjs 官方源在国内拉包慢。上面这条 npmmirror 是现在能用的。

**安装测试**

```bash
npm install express -g
```

装完去 `node_global` 目录里能看到 `express` 文件夹，说明 prefix 生效了。

安装 pnpm：

```bash
npm install -g pnpm
```

> 原文写的是 `npm install -g pnpm@latest-10`，`@latest-10` 不是有效的 tag，会报 `No matching version found`。直接用上面这条，装的是最新版。

如果 VS Code 运行 pnpm install 提示 `无法加载文件 …pnpm.ps1，因为在此系统上禁止运行脚本`，用**管理员身份**运行 PowerShell 执行：

```powershell
Set-ExecutionPolicy RemoteSigned -Scope CurrentUser
```

## Nacos 安装与配置

Nacos 是阿里巴巴推出的一个开源项目，一个更易于构建云原生应用的动态服务发现、配置管理和服务管理平台。Nacos 致力于帮助你发现、配置和管理微服务，提供了一组简单易用的特性集，帮助快速实现动态服务发现、服务配置、服务元数据及流量管理。

**下载**（已上传 123 云盘）

下载地址：[https://github.com/alibaba/nacos/releases](https://github.com/alibaba/nacos/releases)

教程用的版本是 3.0.2。

![下载的 nacos-server 压缩包](../assets/img/env-setup/66-nacos-release.webp)

**解压**

解压到没有中文路径的目录下。

![解压后的 Nacos 目录](../assets/img/env-setup/67-nacos-unzip.webp)

**配置密钥**

2.2 以后的版本（3.x 也一样）默认开启鉴权，直接启动会报：

```text
nacos.core.auth.plugin.nacos.token.secret.key value is empty, please input:
```

密钥有硬性要求：Base64 编码，解码后至少 32 个字符。随便填一串会启动失败。自己生成一个：

```bash
# Git Bash 或 Linux
openssl rand -base64 32

# PowerShell
[Convert]::ToBase64String((1..32 | ForEach-Object { Get-Random -Maximum 256 }))
```

把输出整段贴到 `conf/application.properties` 里：

```properties
nacos.core.auth.enabled=true
nacos.core.auth.plugin.nacos.token.secret.key=刚才生成的那串
nacos.core.auth.server.identity.key=serverIdentity
nacos.core.auth.server.identity.value=security
```

> 原文这里贴了三串现成的密钥。密钥一旦公开，等于谁都能伪造鉴权，所以别用别人文章里的、也别用示例值，自己生成一次就好。

**创建数据库**

MySQL 里执行：

```sql
CREATE DATABASE nacos_config CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
```

再导入解压目录里自带的表结构：

```bash
mysql -uroot -p nacos_config < D:\PROJECT\nacos\conf\mysql-schema.sql
```

**补上数据源**（原文没有这段，但不配启动会失败）

还是 `conf/application.properties`，把数据源指到刚建的库：

```properties
spring.sql.init.platform=mysql
db.num=1
db.url.0=jdbc:mysql://127.0.0.1:3306/nacos_config?characterEncoding=utf8&connectTimeout=1000&socketTimeout=3000&autoReconnect=true&useUnicode=true&useSSL=false&serverTimezone=UTC
db.user.0=root
db.password.0=你的MySQL密码
```

**启动**

Windows 用：

```bash
startup.cmd -m standalone
```

不加 `-m standalone` 会按集群模式起，单机一定失败。

看到 `Nacos started successfully in stand alone mode` 就算起来了，浏览器打开 [http://127.0.0.1:8848/nacos](http://127.0.0.1:8848/nacos)，默认账号密码都是 `nacos`，第一次登录会要求改密码。

## 装完跑一遍这张清单

新开一个 cmd，逐条敲，全部有输出才算环境齐了：

```bash
java -version
javac -version
mvn -v
mysql -V
git --version
node -v
npm -v
pnpm -v
```

再确认三个服务：`services.msc` 里 `MySQL80` 正在运行；Nacos 的 8848 页面能打开；IDEA 里能新建一个 Spring Boot 项目并跑起来。

有一条不通，就回到对应那节看环境变量——九成问题在那儿。
