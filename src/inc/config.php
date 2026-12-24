<?php
/* 站点配置：改这里就够了，不用动别的文件。 */

declare(strict_types=1);

// 上线后换成你的真实域名，带 https、结尾不要斜杠
const DOMAIN    = 'https://xiaozuo.wuaze.com';
const SITE_NAME = '小左爱装机';
const SITE_SUB  = '教程、分享与记录';

// 分类：键是文章 front matter 里的 cat，值是分类页上的说明
const CATS = [
    '教程' => '把一件事拆成能照着做的步骤。',
    '分享' => '用过的东西、读到的段落，和顺手记下的结论。',
    '记录' => '还没有结论的过程，先存着，以后回来补。',
];

// 分类对应的 CSS 色板变量名
const CAT_KEY = ['教程' => 'c1', '分享' => 'c2', '记录' => 'c3'];

const PER_PAGE = 6;                          // 首页列表每页几篇
const SINCE    = '2026-11-20T00:00:00+08:00'; // 建站日，左栏「已运行」用它
const WORDS_PER_MIN = 420;                   // 没填 read 时按这个估阅读时长

// 百度搜索资源平台的 token（普通收录 → 接口调用）。留空就不推百度，只推 IndexNow。
// 去 ziyuan.baidu.com 添加站点，验证通过后能在「普通收录」里看到这一串。
const BAIDU_TOKEN = '';

// 保存文章时顺手推 IndexNow？默认开。
// 实测一次 1 秒左右；连不上会等 3 秒然后放弃，并且 24 小时内不再自动试，
// 所以最多每天卡一次。要是保存明显变慢，把这行改成 false，改用后台「推送收录」。
const PUSH_ON_SAVE = true;

const SITE_ROOT   = __DIR__ . '/..';
const CONTENT_DIR = SITE_ROOT . '/content';
const DATA_DIR    = SITE_ROOT . '/data';
const CACHE_DIR   = DATA_DIR . '/cache';

date_default_timezone_set('Asia/Shanghai');
mb_internal_encoding('UTF-8');
