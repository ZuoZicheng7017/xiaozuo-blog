评论头像来源与许可
==================

风格：Open Peeps
作者：Pablo Stanley
主页：https://www.openpeeps.com/
图库：https://www.dicebear.com/styles/open-peeps/
许可：CC0 1.0 公有领域（Public Domain Dedication）

CC0 的含义：作者已放弃全部著作权，可以复制、修改、分发、商用，
不需要署名，也不需要申请授权。本项目仍然在这里注明出处，只是出于礼貌。

为什么把文件下载到本地、而不是在页面上直接引 https://api.dicebear.com/：
本站不引第三方资源，读者打开页面不应该把 IP 和浏览记录交给别人；
本地文件断网也能显示，速度也更快。

文件：01.svg ~ 48.svg，48 个不同发型/肤色/表情的人物半身像（01 爆炸头 … 48 短辫）。
生成参数固定（seed、head、face、skinColor、backgroundColor），
所以重新生成的图与本目录一致。想换新的，改 seed 即可。

两个坑：
  1. facialHair 随机取值里有几种是「飘带式小胡子」，会画到脸外面去，
     看着像出错。所以统一 facialHairProbability=0，需要胡子的几张
     显式指定 full / chin / goatee（贴在下巴上的那种）。
  2. head 枚举里的 bear 是兽头，48 张里唯一的非人类，已换成普通人像。

站主（小左爱装机）不参与随机：用 assets/avatar.jpg，靠登录态识别。

如果要换成别的可用风格，同一图库里这些是 CC0：
  lorelei / notionists / pixel-art / thumbs / identicon / shapes / rings / thumbs
注意 adventurer、croodles、fun-emoji 等是 CC BY 4.0，用了需要在页面上署名。
