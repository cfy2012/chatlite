# ChatLite 节日特效目录

一个节日 = 这个目录里的一个 `.html` 文件。

- 放进来 → 自动生效（到了开始时间就出现在大家首页；不写开始/结束时间就放进来立刻生效）
- 删掉 → 自动恢复普通界面，不用改任何代码、不用重新部署 ChatLite
- 也支持在管理后台「🪙 金币 / 活动 → 🎪 文件节日特效」直接上传 / 删除

## 文件怎么写

新建一个 `.html`，最前面（`<!-- ... -->` 注释里）写一段元数据：

```html
<!--
chatlite-festival
{
  "id": "newyear",
  "name": "元旦快乐 · 烟花之夜",
  "desc": "首页放一朵大烟花",
  "start": "2026-12-31 00:00",
  "end": "2027-01-03 23:59",
  "enabled": true,
  "mode": "home",
  "wishes": false
}
-->
```

字段说明：

| 字段 | 作用 |
| --- | --- |
| `id` | 唯一英文标识（字母/数字/-/_） |
| `name` | 显示在后台的名称 |
| `desc` | 简介（可选） |
| `start` / `end` | 生效时间段，格式 `YYYY-MM-DD HH:MM`；都留空 = 只要文件在就生效 |
| `enabled` | `false` 临时停用（文件保留） |
| `mode` | `home` = 挂进首页侧栏空白处的 `#homeSeasonSlot`；`global` = 挂到 `body` 最外层（全屏覆盖层） |
| `wishes` | `true` 时允许用户通过许愿接口提交内容（需要自己写表单） |

元数据后面就是正常 HTML，可以写 `<style>`、`<div>`、`<script>`（inline 脚本会按顺序执行，外部 CDN 脚本也支持）。
脚本执行时可以读 `window.__CFL`：`{ id, title, desc, wishes }`，其中 `wishes` 是当前所有许愿条目（含 `event_id`）。

需要保存用户内容时，调用：

```js
await window.ChatLiteFestival.wish(eventId, text, ornament).then(r => { ... r.wish ... });
```

## 自带示例

- `christmas.html`：首页圣诞许愿树 + 全屏飘雪 + 许愿弹层（2026-12-15 ~ 2026-12-28）。

Tips：节日文件按可信管理员内容执行，只上传你自己写的文件；单文件上限约 900KB。