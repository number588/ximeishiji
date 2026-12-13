# ============================================================================
# 版权所有 (c) amulet365
# 联系邮箱：706306221@qq.com
# 未经授权，不得复制、传播或用于商业用途。
# ============================================================================
#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
西美市集 · 用户头像生成器
------------------------------------------------------------------
运行：python tools/gen_avatars.py
输出：assets/avatars/m01.svg ~ m25.svg（男性）、f01.svg ~ f25.svg（女性）
说明：纯 SVG 扁平插画，无外部依赖；每个头像 = 发型 × 发色 × 肤色 × 衣服色 × 背景色，
      25 个组合各不相同；男性带胡须/眼镜点缀，女性带耳环/睫毛点缀。
"""
import os

OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "assets", "avatars")

SKINS = ["#F7D3B5", "#EFC19E", "#DDA579", "#C08552", "#8D5A3B"]
HAIRS = ["#2B2B2B", "#4A3222", "#7B4A2D", "#B06A2C", "#5C5C66"]
SHIRTS = ["#FF6B35", "#2F6CC8", "#2FA37A", "#8B5CF6", "#E4577A", "#37474F"]
BGS = ["#FFF1EB", "#EAF2FD", "#E9F7F1", "#F3EAF8", "#FFF6D9", "#EDF1F6"]

MALE_HAIR = ["crop", "side", "buzz", "curly", "quiff"]
FEMALE_HAIR = ["long", "bob", "ponytail", "bun", "wavy"]


def hair_male(style, color, skin):
    """男性发型（画在脸后或脸上方）"""
    if style == "crop":
        return f'<path d="M30 44c0-13 8-21 18-21s18 8 18 21c0 2-1 3-2 2-3-6-8-9-16-9s-13 3-16 9c-1 1-2 0-2-2z" fill="{color}"/>'
    if style == "side":
        return (f'<path d="M30 44c-1-14 8-22 18-22 11 0 19 8 18 20-3-2-5-6-9-7-6 4-16 5-24 3-2 2-3 4-3 6z" fill="{color}"/>')
    if style == "buzz":
        return f'<path d="M31 42c0-11 7-18 17-18s17 7 17 18c0 1-1 2-2 1-3-8-8-11-15-11s-12 3-15 11c-1 1-2 0-2-1z" fill="{color}" opacity="0.92"/>'
    if style == "curly":
        circles = "".join(
            f'<circle cx="{cx}" cy="{cy}" r="7" fill="{color}"/>'
            for cx, cy in [(36, 34), (46, 29), (56, 30), (63, 37), (33, 42), (66, 44)]
        )
        return circles
    # quiff
    return (f'<path d="M30 43c0-12 6-22 14-24 4 6 12 8 20 8 3 6 3 12 2 16-4-9-10-13-19-13-9 0-14 4-17 13z" fill="{color}"/>')


def hair_female(style, color, skin):
    """女性发型"""
    if style == "long":
        return (f'<path d="M28 44c0-14 8-23 20-23s20 9 20 23v26c0 3-4 4-6 2V46c0-9-6-14-14-14s-14 5-14 14v26c-2 2-6 1-6-2z" fill="{color}"/>')
    if style == "bob":
        return (f'<path d="M29 45c0-14 8-23 19-23s19 9 19 23v10c0 3-3 5-6 4-1-8-2-14-5-17-5 3-11 4-19 3-2 3-2 8-2 14-3 1-6-1-6-4z" fill="{color}"/>')
    if style == "ponytail":
        return (f'<path d="M30 43c0-13 8-21 18-21s18 8 18 21c0 2-2 3-3 1-3-7-8-10-15-10s-12 3-15 10c-1 2-3 1-3-1z" fill="{color}"/>'
                f'<path d="M66 40c7 4 9 12 7 20-1 3-6 3-7 0-2-6-2-12-4-16z" fill="{color}"/>')
    if style == "bun":
        return (f'<circle cx="48" cy="20" r="8" fill="{color}"/>'
                f'<path d="M30 44c0-12 8-20 18-20s18 8 18 20c0 2-2 3-3 1-4-7-8-9-15-9s-11 2-15 9c-1 2-3 1-3-1z" fill="{color}"/>')
    # wavy
    return (f'<path d="M28 46c0-15 8-24 20-24s20 9 20 24c0 8-2 16-4 22-3 1-5-1-4-4 3-8 3-16 1-22-4 4-9 5-13 5s-9-1-13-5c-2 6-2 14 1 22 1 3-1 5-4 4-2-6-4-14-4-22z" fill="{color}"/>')


def avatar(kind, idx):
    """生成单个头像 SVG 字符串"""
    skins = SKINS[idx % len(SKINS)]
    hair_color = HAIRS[(idx // 2) % len(HAIRS)]
    shirt = SHIRTS[(idx * 3) % len(SHIRTS)]
    bg = BGS[idx % len(BGS)]
    skin = skins

    if kind == "m":
        style = MALE_HAIR[idx % len(MALE_HAIR)]
        hair = hair_male(style, hair_color, skin)
        extra = ""
        if idx % 5 == 0:      # 胡子
            extra += f'<path d="M38 60c2 6 6 9 10 9s8-3 10-9c-3 2-6 3-10 3s-7-1-10-3z" fill="{hair_color}" opacity="0.85"/>'
        if idx % 4 == 1:      # 眼镜
            extra += ('<g fill="none" stroke="#37474F" stroke-width="1.8">'
                      '<circle cx="41" cy="52" r="6"/><circle cx="57" cy="52" r="6"/>'
                      '<path d="M47 52h4M35 51l-4-2M63 51l4-2"/></g>')
        eyes = ('<circle cx="41" cy="53" r="2.3" fill="#22303C"/>'
                '<circle cx="57" cy="53" r="2.3" fill="#22303C"/>')
        brows = ('<path d="M36 46c3-2 7-2 9 0M53 46c3-2 7-2 9 0" fill="none" '
                 'stroke="#3A2A20" stroke-width="2" stroke-linecap="round"/>')
    else:
        style = FEMALE_HAIR[idx % len(FEMALE_HAIR)]
        hair = hair_female(style, hair_color, skin)
        extra = ""
        if idx % 3 == 0:      # 耳环
            extra += ('<circle cx="31" cy="59" r="2.2" fill="#E7B23C"/>'
                      '<circle cx="65" cy="59" r="2.2" fill="#E7B23C"/>')
        if idx % 4 == 2:      # 眼镜
            extra += ('<g fill="none" stroke="#5C4B3B" stroke-width="1.8">'
                      '<circle cx="41" cy="52" r="6"/><circle cx="57" cy="52" r="6"/>'
                      '<path d="M47 52h4M35 51l-4-2M63 51l4-2"/></g>')
        eyes = ('<circle cx="41" cy="53" r="2.4" fill="#22303C"/>'
                '<circle cx="57" cy="53" r="2.4" fill="#22303C"/>')
        brows = ('<path d="M36 46c3-2 7-2 9 0M53 46c3-2 7-2 9 0" fill="none" '
                 'stroke="#3A2A20" stroke-width="1.8" stroke-linecap="round"/>')
        extra += ('<path d="M35 49l-3-1M63 49l3-1" stroke="#22303C" stroke-width="1.4" stroke-linecap="round"/>')

    return f'''<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 96 96" width="96" height="96" role="img">
  <title>西美市集头像 {kind}{idx+1:02d}</title>
  <circle cx="48" cy="48" r="48" fill="{bg}"/>
  <path d="M18 96c0-15 13-25 30-25s30 10 30 25z" fill="{shirt}"/>
  <path d="M42 66h12v12a6 6 0 0 1-12 0z" fill="{skin}"/>
  <ellipse cx="48" cy="50" rx="18" ry="20" fill="{skin}"/>
  <circle cx="30" cy="52" r="3.4" fill="{skin}"/>
  <circle cx="66" cy="52" r="3.4" fill="{skin}"/>
  {hair}
  {brows}
  {eyes}
  <path d="M43 62c2 2 8 2 10 0" fill="none" stroke="#B36A5A" stroke-width="2" stroke-linecap="round"/>
  <circle cx="35" cy="58" r="3" fill="#F19A8E" opacity="0.35"/>
  <circle cx="61" cy="58" r="3" fill="#F19A8E" opacity="0.35"/>
  {extra}
</svg>
'''


def main():
    os.makedirs(OUT, exist_ok=True)
    count = 0
    for kind in ("m", "f"):
        for i in range(25):
            name = f"{kind}{i+1:02d}.svg"
            with open(os.path.join(OUT, name), "w", encoding="utf-8") as f:
                f.write(avatar(kind, i))
            count += 1
    print(f"生成完成：{count} 个头像 → {OUT}")


if __name__ == "__main__":
    main()
