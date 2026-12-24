NotoSansSC-Regular.ttf
======================

用途
    生成文章分享卡（assets/og/<slug>.png）时给 GD 画中文用。
    只在 PHP 里被 imagettftext() 读取，CSS 没有引用它，读者页面不会下载。

来源
    Noto Sans SC（思源黑体），Google / Adobe 出品。
    母版：Windows 自带的 NotoSansSC-VF.ttf（可变字体，字重 100–900），
    用 fontTools 固定到 wght=400，再按字符集裁剪成静态 TTF。

许可
    SIL Open Font License 1.1，允许嵌入、修改、再分发，包括商用。
    副本见同目录 OFL.txt。裁剪后的字体仍沿用同一许可，
    分发时请保留 OFL.txt。

子集范围
    ASCII 可见字符（0x20–0x7E）
    GB2312 全部 7542 个字符（符号区 + 一级汉字 + 二级汉字）
    常用全角标点与连接符：「」『』【】——…·《》〈〉等

    覆盖日常写作够用。如果标题里出现生僻字（人名、专业术语），
    缺字会显示成方框。补字的做法：

        pip install fonttools
        python -m fontTools.subset 母版.ttf --text-file=字符表.txt \
            --output-file=NotoSansSC-Regular.ttf --no-hinting --layout-features=''

    字符表里加上需要的字，重新生成覆盖同名文件即可，不必改代码。

体积
    2.2 MB。想压小可以只保留 GB2312 一级汉字（3755 字），约 1.1 MB，
    代价是二级汉字（较生僻的）会缺。
