---
title: Windows10/11命令行激活教程
date: 2026-12-23 18:57
updated: 2026-12-23
cat: 教程
tags: 装机，系统激活，系统工具
lead: 装完 Windows 系统后，桌面右下角迟早会冒出「激活 Windows」的水印，设置里也会显示未激活。这篇文章带你一块用命令行代码激活系统，不用再求人。
read: 1
pin: 1
---
一条命令永久激活windows11
在我们安装的windows10/11系统，有时候右下角会出现激活系统的水印，非常的讨人厌
打开设置，在系统选项里，可以看到，windows处于未激活的状态
关于激活，首先，在windows搜索框里搜索powershell，然后使用管理员身份运行
打开powershell
然后执行下面两个命令其中一个即可
irm https://massgrave.dev/get | iex
or
irm https://get.activated.win | iex
![](../assets/img/2026-12/u-20261223-ac822d.png)
命令输入完成后，回车，等待一会，会出现一个弹框，如图
![](../assets/img/2026-12/u-20261223-7847ee.png)
然后选择输入1，等待系统激活，下图是已经激活完成的界面
![](../assets/img/2026-12/u-20261223-2dbbb5.png)
然后，验证一下是否真的已经永久激活，我们打开win+R键，输入slmgr.vbs -xpr
然后回车可以看到一个弹框，此处已经显示永久激活
![](../assets/img/2026-12/u-20261223-2e9248.png)
或者可以在系统设置里面查看，已经没有刚才的激活提示了
![](../assets/img/2026-12/u-20261223-824181.png)
