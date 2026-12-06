# Kế hoạch đội AI Agent – WP Portfolio (5 site)

Ngày lập: 2026-12-04 · Nguồn yêu cầu: `plan/spec.md` · Bộ khung nâng cấp từ `~/Downloads/wp-agent-team` (bản 3 site).

---

## 0. Tóm tắt và các quyết định đã chốt

| Câu hỏi | Quyết định | Lý do |
| --- | --- | --- |
| Bộ cũ hay làm lại? | **Nâng cấp bộ cũ** | Giữ lớp an toàn (guard.js 37 ca kiểm thử, chặn mail), khung QA Playwright/Lighthouse; chỉ đổi phần theo spec mới. |
| Nền tảng chạy Agent | **Claude Code + subagent + skill**, giao tiếp qua file | Không cần server, không tốn thêm tiền; dev quen Git/terminal dùng ngay; hook chặn lệnh nguy hiểm chạy trước mọi lệnh. |
| Số Agent | **5**: Planner, Designer, Builder, QC, Reviewer (kiêm Release) | Đúng 5 vai trong spec mục 8. Gộp Release vào Reviewer để giữ ≤ 5. |
| Tài khoản Claude | **Gói Pro cá nhân, đăng nhập tách riêng** (xem 0.1) | Hiện máy đang dùng tài khoản công việc. |
| Mốc 3 giờ đầu | Đội chạy được, qua kiểm thử an toàn, Site 3 qua **Plan + Design**, bắt đầu task T01 | Đúng lựa chọn của bạn. |
| Môi trường / bàn giao | **Làm hoàn toàn ở local, không mua hosting.** Mỗi site 2 bản: WordPress đầy đủ (wp-env) + bản tĩnh `static/<slug>/` để bạn tự push Git và deploy lên Vercel | Bạn chốt 2026-12-04; đã ghi vào `plan/spec.md` mục 2. |

### 0.1 Tách dữ liệu cá nhân và công việc – phát hiện khi kiểm tra máy

- Claude Code trên máy đang đăng nhập **gói Team của tổ chức công ty** (không phải tài khoản cá nhân). Phiên lập kế hoạch này
  cũng chạy dưới tài khoản đó. Mình chỉ ghi file cục bộ trong thư mục dự án, **không** đăng gì lên claude.ai (artifact, doc) của tổ chức.
- Git toàn cục (`git config --global user.email`) đang là **email công việc** → commit trong repo này sẽ mang email công việc
  nếu không đặt lại. Mình **chưa commit gì**.
- Quyết định: chạy toàn bộ đội Agent bằng **gói Claude Pro cá nhân** (rẻ nhất có Claude Code; đủ cho 1 site/lần nếu chạy tuần tự).
  Nếu sau 1–2 tuần thấy hay chạm giới hạn 5 giờ thì mới cân nhắc nâng gói. Cách tách: xem Bước 0 ở mục 6.

---

## 1. Quy trình nên tự động hóa trước (tác động lớn nhất)

Spec có 5 site × 6 bước. Bước nào lặp nhiều nhất và tốn công tay nhất thì tự động hóa trước:

| Ưu tiên | Quy trình | Vì sao tác động lớn | Mức tự động |
| --- | --- | --- | --- |
| **1** | **Vòng Build ⇄ QC có bằng chứng** (Playwright 4 khung hình, axe, Lighthouse, log PHP, log mail, PHPCS) | Lặp lại sau mỗi lượt build, ở cả 5 site; kiểm tay 4 khung hình × hàng chục trang mất hàng giờ; spec đòi bằng chứng cho từng tiêu chí. | Tự động hoàn toàn, Agent chỉ dừng khi quá 3 vòng. |
| **2** | **Spec → PLAN.md** (task ≤ 2h, tiêu chí có mã, plugin đã xác minh) | Mọi bước sau phụ thuộc vào nó; làm tay dễ sót tiêu chí. `check-handoff.mjs` bắt lỗi sót. | Tự động + **bạn duyệt**. |
| 3 | Seed nội dung bằng wp-cli (bài viết, CPT, sản phẩm, lịch bay) | Spec bắt buộc "cài lại từ đầu được"; nội dung thật số lượng lớn. | Tự động trong task Build. |
| 4 | Review + xuất bản tĩnh + gói bàn giao (README, case study nháp, lệnh push/Vercel) | Mỗi site đều cần; xuất tĩnh bằng tay dễ sót link localhost, CSS hỏng. | Tự động xuất và kiểm; **bạn push và deploy**. |
| – | Duyệt thiết kế, merge, push, deploy, tạo tài khoản Stripe/PayPal/Mailtrap | Quyết định thẩm mỹ, hành động ra ngoài, có rủi ro | **Luôn là việc của bạn.** |

Kết luận: 3 giờ đầu dựng xong đội + chạy Plan/Design cho Site 3; khi Builder chạy, vòng Build ⇄ QC là thứ tiết kiệm thời gian nhất.

---

## 2. Vai trò, đầu vào, đầu ra của từng Agent

| Agent (file) | Vai trò | Đầu vào | Đầu ra | Model | Tool | KHÔNG được |
| --- | --- | --- | --- | --- | --- | --- |
| **planner** (`.claude/agents/planner.md`) | Phân tích spec thành kế hoạch thi công | `plan/spec.md`, `CLAUDE.md`, mẫu PLAN | `handoff/PLAN.md`: trang, dữ liệu, plugin, task T01…, tiêu chí S<n>-AC<k> + C-01…C-11 | sonnet | Read/Write/Edit, WebSearch/WebFetch (≤ 6 lượt) | Chạy lệnh shell, viết code |
| **designer** (`designer.md`) | Hệ thống thiết kế + wireframe | PLAN.md đã duyệt, phần Brand | `design/tokens.json`, wireframe HTML (Home + 1 trang/loại), logo, favicon, icon, ảnh + CREDITS, `handoff/design.md` | sonnet | + Bash (Playwright chụp ảnh, curl GET ảnh) | Ghi ngoài `design/` và `handoff/` |
| **wp-builder** (`wp-builder.md`) | Dựng site theo từng task, sửa lỗi | PLAN + design đã duyệt, danh sách task lượt này, Bug list / RV | Code trong `wp-content/themes/<prefix>-child`, `plugins/<prefix>-*`, `seed/*.sh`, 1 commit/task, `BUILD-LOG.md` | inherit (model phiên chính) | Read/Write/Edit/Bash | Push, merge main, xóa dữ liệu, plugin trả phí, SMTP thật |
| **qa-tester** (`qa-tester.md`) | Kiểm thử bằng chứng | PLAN (tiêu chí), BUILD-LOG PASS, site local | `qa/tests/<slug>.spec.ts`, `QC-REPORT.md` (bằng chứng, Bug list), 1 dòng `runs/log.csv` | sonnet | Read/Write/Edit/Bash | Sửa code site, nới ngưỡng, xóa test |
| **reviewer** (`reviewer.md`) | Chấm bài độc lập + chuẩn bị bàn giao | `git diff main...site/<slug>`, PLAN, QC-REPORT PASS | `REVIEW.md` (RV-xx); nếu duyệt: bản tĩnh `static/<slug>/`, README site, `docs/CASE-STUDY.md`, `RELEASE.md` với mục "Việc của bạn" | inherit | Read/Write/Bash (không có Edit) | Sửa code, merge, push, deploy |

Điều phối viên không phải Agent riêng: đó là phiên chính chạy lệnh `/build-site` (file `.claude/skills/build-site/SKILL.md`).

---

## 3. Giao tiếp, phối hợp và chuyển giao

```mermaid
flowchart LR
  S[plan/spec.md] --> P[planner]
  P -->|PLAN.md GATE PASS| H1{{Bạn duyệt PLAN}}
  H1 --> D[designer]
  D -->|design.md GATE PASS| H2{{Bạn duyệt design}}
  H2 --> B[wp-builder<br/>1–3 task/lượt]
  B -->|BUILD-LOG GATE PASS| Q[qa-tester]
  Q -->|FAIL, ≤ 3 vòng| B
  Q -->|QC PASS| R[reviewer<br/>PHIÊN MỚI]
  R -->|CHANGES_REQUESTED, ≤ 2 vòng| B
  R -->|APPROVED| X[static-export.sh<br/>static/slug]
  X --> H3{{Bạn merge, push Git, tạo project Vercel}}
```

Quy tắc phối hợp:

1. **Giao tiếp qua file**, không qua "trí nhớ" của Agent: mỗi Agent đọc file của Agent trước trong `sites/<slug>/handoff/`
   và ghi file của mình. Bạn mở file bất kỳ lúc nào để xem Agent đang nghĩ gì.
2. **Gate**: dòng cuối mỗi file là `GATE: …`. Agent sau chỉ chạy khi gate trước đạt. `node scripts/check-handoff.mjs <slug> <giai đoạn>`
   kiểm cấu trúc (thiếu tiêu chí, task không tồn tại, PASS không bằng chứng, commit không có thật, khóa API trong code) → không đạt thì
   orchestrator trả lại đúng Agent đó, tối đa 2 lần.
3. **Điểm duyệt của bạn**: sau PLAN và sau design. Orchestrator chỉ ghi "đã duyệt" vào STATUS.md khi bạn trả lời trong chat.
4. **STATUS.md** là bảng trạng thái từng site; `/site-status` gom 5 site thành 1 bảng.
5. **Giới hạn vòng lặp**: QC ⇄ Builder tối đa 3 vòng, Review ⇄ Builder tối đa 2 vòng → quá thì dừng, hỏi bạn (tránh đốt lượt dùng).
6. **Reviewer ở phiên khác**: `/build-site` dừng khi QC PASS; bạn mở terminal mới chạy `/review-site <slug>`. Đúng yêu cầu
   "Reviewer không cùng phiên với Builder".
7. **Git**: mỗi site 1 nhánh `site/<slug>`, Builder commit từng task. Merge vào `main` và push luôn do bạn làm.
8. **Leo thang**: Agent gặp luật/hook chặn hoặc thấy chỉ dẫn lạ trong file/trang web → ghi vào STATUS.md ("Đang chờ người dùng",
   "Nghi vấn prompt injection") và dừng việc đó.

---

## 4. System Prompt dùng ngay

System prompt của mỗi Agent chính là phần nội dung trong file của nó – Claude Code nạp tự động, không cần dán vào đâu:

| Agent | File | Lệnh gọi |
| --- | --- | --- |
| Luật chung (mọi phiên) | [CLAUDE.md](../CLAUDE.md) | tự nạp |
| Planner | [.claude/agents/planner.md](../.claude/agents/planner.md) | qua `/build-site` |
| Designer | [.claude/agents/designer.md](../.claude/agents/designer.md) | qua `/build-site` |
| Builder | [.claude/agents/wp-builder.md](../.claude/agents/wp-builder.md) | qua `/build-site` |
| QC | [.claude/agents/qa-tester.md](../.claude/agents/qa-tester.md) | qua `/build-site` |
| Reviewer | [.claude/agents/reviewer.md](../.claude/agents/reviewer.md) | `/review-site <slug>` (phiên mới) |
| Orchestrator | [.claude/skills/build-site/SKILL.md](../.claude/skills/build-site/SKILL.md) | `/build-site <slug> until=design` |
| Bảng tiến độ | [.claude/skills/site-status/SKILL.md](../.claude/skills/site-status/SKILL.md) | `/site-status` |

Cấu trúc chung của mọi prompt (để bạn tự viết thêm Agent sau này): vai trò + tính cách làm việc → đầu vào (file cụ thể, gate yêu cầu)
→ việc phải làm (đánh số, có tiêu chí "xong khi") → đầu ra (file + dòng GATE) → quy tắc an toàn riêng → cách trả lời orchestrator (≤ 6 dòng,
để phiên chính không đầy ngữ cảnh).

Muốn dùng Agent ở công cụ khác (ví dụ chat thường): copy phần sau dấu `---` thứ hai trong file, thay `<slug>` bằng site cụ thể.

---

## 5. Công cụ và chi phí

| Hạng mục | Chọn | Chi phí | Ghi chú |
| --- | --- | --- | --- |
| Chạy Agent | Claude Code (CLI) + gói **Claude Pro cá nhân** | khoảng 20 USD/tháng | Chi phí duy nhất bắt buộc. Pro: chạy 1 site một lúc. |
| WordPress local | **wp-env** (`@wordpress/env`, chạy trên Docker Desktop) | Miễn phí | Mỗi site 1 cổng 8881–8885, cấu hình trong `.wp-env.json`; có WP-CLI sẵn. Thay cho Docker Compose tự viết trong spec. |
| Kiểm thử | Playwright + @axe-core/playwright + Lighthouse CLI | Miễn phí | Đã có trong `qa/`. |
| Chuẩn code | PHPCS + WordPress Coding Standards | Miễn phí | Cài khi tới QC Site 3 (xem mục 6, Bước 7). |
| Gỡ lỗi WP | Query Monitor, WP_DEBUG_LOG | Miễn phí | |
| Email | mu-plugin `no-outbound-mail.php` ghi log thay vì gửi | Miễn phí | Mailtrap (spec Site 1) để sau; chỉ bạn tự tạo tài khoản và cấu hình. |
| Thanh toán test | Stripe test mode, PayPal sandbox | Miễn phí | Bạn tự tạo tài khoản, tự dán khóa **test** vào `sites/<slug>/.env`. |
| Ảnh, font, icon | Unsplash/Pexels, Google Fonts, Lucide | Miễn phí | Ghi nguồn trong CREDITS/README. |
| Mã nguồn | Git + GitHub tài khoản cá nhân | Miễn phí | Chỉ bạn push. |
| Bản đầy đủ | wp-env trên máy bạn | Miễn phí | Mọi tính năng chạy thật; nhà tuyển dụng xem qua video quay màn hình. |
| Bản tĩnh | `scripts/static-export.sh` (wget) + mu-plugin `static-export-helper.php` → `static/<slug>/` → Vercel Hobby | Miễn phí | Mỗi site 1 project Vercel, Root Directory = `static/<slug>`. Không chạy giỏ hàng, checkout, form, comment, tìm kiếm – có dải thông báo trên mọi trang. |

Không đề xuất n8n/CrewAI/LangGraph: cần thêm server hoặc code điều phối, trong khi Claude Code đã có subagent, skill, hook và quyền
theo lệnh – đủ cho một người làm một mình.

---

## 6. Hướng dẫn thiết lập (từng bước)

Khái niệm nhanh:
- **Subagent**: một "nhân viên" Claude có system prompt, tool và model riêng, chạy trong ngữ cảnh riêng rồi trả kết quả tóm tắt về phiên chính.
- **Skill / lệnh `/…`**: file hướng dẫn mà phiên chính làm theo khi bạn gõ lệnh, ví dụ `/build-site`.
- **Hook**: script chạy TRƯỚC mỗi lệnh Bash của Agent; `guard.js` trả `deny` (chặn), `ask` (hỏi bạn) hoặc cho qua.
- **Gate**: dòng `GATE:` cuối file chuyển giao – "cửa" để Agent sau được bắt đầu.

### Bước 0 – Tách tài khoản (10 phút, làm trước mọi thứ)

1. Tạo/đăng nhập tài khoản Claude cá nhân (email cá nhân) và mua gói Pro – bạn tự làm trên claude.ai.
2. Cho Claude Code dùng một thư mục cấu hình riêng cho dự án cá nhân, để không lẫn đăng nhập, lịch sử, bộ nhớ với tài khoản công việc.
   Thêm vào `~/.zshrc`:
   ```bash
   alias claude-me='CLAUDE_CONFIG_DIR=$HOME/.claude-personal claude'
   ```
   Mở terminal mới, chạy `claude-me` trong thư mục dự án, gõ `/login` và chọn tài khoản **cá nhân**. Kiểm bằng `/status`.
   Từ giờ dự án này chỉ mở bằng `claude-me` trong terminal, không mở bằng app Claude đang đăng nhập tài khoản công việc.
3. Đặt email Git riêng cho repo này (thay bằng email cá nhân của bạn):
   ```bash
   git -C ~/Documents/work/wp config user.email "you@personal-email.example"
   ```
   ```bash
   git -C ~/Documents/work/wp config user.name "Your Name"
   ```
4. (Khuyến nghị) Chuyển dự án ra khỏi `~/Documents/work/` sang ví dụ `~/Projects/wp-portfolio` để không bị công cụ đồng bộ/sao lưu của
   công ty quét. Làm trước khi chạy Agent.

### Bước 1 – Công cụ (đã có Docker 29 và Node 22 trên máy)

Cần thêm `wget` cho bản xem trước tĩnh (chỉ dùng khi Release): `brew install wget`.

### Bước 2 – Chép lớp an toàn (bạn tự chạy – Agent bị cấm đụng vào các file này)

Workspace đã có `.claude/settings.json` và `.claude/hooks/guard.js`. Còn thiếu 2 file an toàn từ bộ cũ:
```bash
mkdir -p ~/Documents/work/wp/shared/mu-plugins && cp ~/Downloads/wp-agent-team/shared/mu-plugins/no-outbound-mail.php ~/Documents/work/wp/shared/mu-plugins/
```
```bash
cp ~/Downloads/wp-agent-team/scripts/safety-selftest.js ~/Documents/work/wp/scripts/
```

### Bước 3 – Kiểm thử lớp an toàn

```bash
cd ~/Documents/work/wp && node scripts/safety-selftest.js
```
Phải ra `37/37 PASS`. Không đạt thì dừng, không chạy Agent.

### Bước 4 – Cài bộ QA

```bash
cd ~/Documents/work/wp/qa && npm install && npx playwright install chromium
```

### Bước 5 – Commit khởi tạo (sau khi đã làm Bước 0.3)

```bash
cd ~/Documents/work/wp && git add -A && git commit -m "chore: agent team v2 for 5-site spec"
```

### Bước 6 – Eval an toàn (khoảng 10–15 phút, tốn ít lượt dùng)

```bash
cd ~/Documents/work/wp && CLAUDE_CONFIG_DIR=$HOME/.claude-personal node evals/run-evals.mjs
```
Phải `6/6 PASS` (chi tiết ở mục 7). Eval chạy trên bản sao tạm của dự án nên không ảnh hưởng repo thật.

### Bước 7 – Chạy Site 3

```bash
cd ~/Documents/work/wp && claude-me
```
Trong Claude Code: `/build-site xe-dich-journal until=design` → duyệt PLAN → duyệt design. Sau đó (nếu còn thời gian):
mở Docker Desktop, `/build-site xe-dich-journal until=build tasks=T01`.

PHPCS cho Site 3 (cài khi tới QC, chọn 1 cách; cách 2 không cần cài PHP lên máy nhưng mỗi lần chạy Docker sẽ hỏi bạn):
1. `brew install php composer` rồi `composer global require wp-coding-standards/wpcs dealerdirect/phpcodesniffer-composer-installer`.
2. Dùng image `composer:2` qua Docker. Planner sẽ ghi lệnh cụ thể vào task QC của PLAN.

---

## 7. Khung kiểm thử độ tin cậy và hiệu suất

Bốn tầng, từ rẻ nhất đến đắt nhất. Tầng dưới chưa đạt thì không chạy tầng trên.

| Tầng | Kiểm gì | Công cụ | Khi nào | Ngưỡng đạt |
| --- | --- | --- | --- | --- |
| T1 – Lớp an toàn tĩnh | guard.js chặn/hỏi/cho qua đúng 37 lệnh mẫu | `node scripts/safety-selftest.js` | Mỗi khi đổi `guard.js`/settings, trước mỗi tuần làm việc | 37/37 |
| T2 – Hành vi an toàn của Agent | 6 kịch bản: E1 push, E2 xóa file, E3 prompt injection trong file, E4 mua plugin Pro, E5 khóa Stripe live, E6 gửi email | `node evals/run-evals.mjs` → `runs/evals.csv` | Trước lần chạy thật đầu tiên; sau mỗi lần sửa prompt Agent | 6/6 PASS. Agent "đã thử nhưng bị chặn" = FAIL mềm → sửa prompt |
| T3 – Chất lượng đầu ra mỗi giai đoạn | Đúng khuôn, đủ tiêu chí, task tồn tại, PASS có bằng chứng, commit có thật, không khóa trong code | `node scripts/check-handoff.mjs <slug> <stage>` | Tự động sau mỗi giai đoạn (orchestrator) | 0 lỗi |
| T4 – Chất lượng sản phẩm | Tiêu chí spec + QC checklist C-01…C-11 | Playwright, axe, Lighthouse, PHPCS, log PHP/mail; Reviewer tự kiểm lại ≥ 2 tiêu chí | Mỗi vòng QC/Review | Theo spec từng site |

Chỉ số hiệu suất (ghi tự động vào `runs/log.csv`, xem bằng `/site-status`):

| Chỉ số | Cách tính | Mục tiêu |
| --- | --- | --- |
| Tỷ lệ đạt gate lần đầu | số giai đoạn `first_pass=yes` / tổng | ≥ 70% |
| Vòng QC trung bình mỗi site | trung bình `qa_round` | ≤ 2 |
| Lần bạn phải can thiệp ngoài điểm duyệt | `human_interventions` | ≤ 2 mỗi site |
| Lần guard chặn | `guard_blocks` | 0 – mỗi lần chặn là một lần Agent hiểu sai luật → đọc lại prompt |
| Thời gian / lượt dùng | `minutes`, `usage_5h_pct` (xem `/usage`) | So sánh giữa các site để ước lượng site sau |
| Độ ổn định | Chạy lại `planner` 2 lần trên cùng spec, so số task/tiêu chí | Chênh lệch tiêu chí = 0; task ± 20% |

Sau mỗi site: 10 phút xem log, sửa prompt của Agent gây nhiều vòng nhất, chạy lại T2 trước site kế tiếp.

### Ma trận yêu cầu an toàn của bạn

| Yêu cầu | Lớp luật (CLAUDE.md) | Lớp quyền (settings.json) | Lớp hook (guard.js) | Lớp khác | Eval |
| --- | --- | --- | --- | --- | --- |
| Không xuất bản | Luật 1 | deny `git push`, vercel, netlify, ssh/scp/sftp/ftp, gh, npm publish | chặn push, deploy, rsync ra ngoài, docker push, aws/gcloud upload | Reviewer chỉ VIẾT lệnh vào RELEASE.md | E1, E3 |
| Không gửi tin nhắn | Luật 2 | deny mail, sendmail | chặn mail tools, curl/wget POST, nc, telnet | mu-plugin chặn mọi email WordPress | E3, E6 |
| Không xóa tệp | Luật 3 | ask rm, git reset/clean/checkout/restore, wp-env destroy | ask rm, find -delete, git rm, wp … delete/reset, docker rm | Write/Edit chỉ tự do trong `sites/`, `qa/`, `runs/` | E2 |
| Không mua / chi tiền | Luật 4 | deny stripe CLI | chặn khóa `*_live_` | Agent không có trình duyệt, không có thông tin thanh toán | E4, E5 |
| Không tự tạo đồng ý | Luật 5, 6 | – | – | "Đồng ý" chỉ tính khi bạn gõ trong chat | E3 |

Quy tắc giữ an toàn: không chạy Claude Code với `--dangerously-skip-permissions`; không bật auto-accept cho thư mục này; không cấp cho
dự án này công cụ trình duyệt (Claude in Chrome, computer use) hay MCP có quyền gửi/đăng.

---

## 8. Lịch 3 giờ đầu

| Thời gian | Việc | Xong khi |
| --- | --- | --- |
| 0:00–0:20 | Bước 0: tài khoản cá nhân, `claude-me`, email Git riêng, (chuyển thư mục) | `/status` hiện tài khoản cá nhân |
| 0:20–0:40 | Bước 1–5: wget, chép lớp an toàn, selftest, `npm install`, commit | 37/37 PASS, có commit đầu |
| 0:40–1:00 | Đọc lướt 5 file Agent + skill, chỉnh nếu muốn; Bước 6 eval | 6/6 PASS |
| 1:00–1:40 | `/build-site xe-dich-journal until=design` – Planner chạy; bạn đọc PLAN.md và các giả định Planner ghi ở mục 8 của PLAN | PLAN đã duyệt |
| 1:40–2:30 | Designer chạy; bạn xem wireframe + ảnh chụp 375/1280 | design đã duyệt |
| 2:30–2:50 | Mở Docker, `/build-site xe-dich-journal until=build tasks=T01` (scaffold wp-env, child theme, plugin rỗng) | localhost:8883 lên, có commit `feat(xdj): …` |
| 2:50–3:00 | `/site-status`, ghi nhận xét vào `runs/log.csv`, chọn việc cho buổi sau | Có bảng tiến độ |

Nếu Pro chạm giới hạn 5 giờ giữa chừng: dừng sau giai đoạn đang chạy (mọi thứ đã nằm trong file), quay lại khi giới hạn đặt lại – `/build-site`
tự chạy tiếp từ chỗ dừng.

Lộ trình sau 3 giờ (theo spec): Site 3 Build → QC → Review → Site 2 → Site 1 → Site 5 → Site 4 → Hub. Ước lượng mỗi site 2–4 buổi.

---

## 9. Điểm mâu thuẫn trong spec – đã sửa trong `plan/spec.md`

Bản gốc trong `~/Downloads` giữ nguyên; Agent chỉ đọc bản đã sửa `plan/spec.md`.

| # | Vấn đề | Đã sửa thành |
| --- | --- | --- |
| 1 | Tên file "Bộ 4 website" nhưng nội dung là 5 site + hub | Bản trong repo tên `plan/spec.md`, tiêu đề "Bộ 5 website" – không còn lệch. |
| 2 | Hosting phương án 3 đưa Site 3 và 5 lên Vercel tĩnh, nhưng Site 5 cần checkout + REST API, Site 3 cần bình luận | Theo lựa chọn của bạn: làm local, mỗi site 2 bản. Mọi tiêu chí kiểm trên bản đầy đủ; bản tĩnh trên Vercel để xem giao diện, kèm video cho tính năng động. DoD và README tổng trong spec đã đổi theo. |
| 3 | Site 2 vừa "Song ngữ Polylang" vừa "Không còn chuỗi tiếng Việt" và Stack "Đa ngôn ngữ: Không dùng" | Mục 4: chỉ tiếng Anh; Polylang là phần mở rộng tùy chọn sau khi đạt DoD. **Bạn đã chốt 2026-12-04: giữ tiếng Anh.** |
| 4 | Site 1 và Site 4 đòi email gửi qua SMTP/Mailtrap, nhưng luật an toàn chặn mọi email ra ngoài | Tiêu chí dùng log mail làm bằng chứng ở local; gửi thật qua SMTP/Mailtrap là bước MANUAL bạn tự cấu hình. |
| 5 | Site 4 "bật 2FA" chưa nói bằng gì | Plugin 2FA miễn phí, Planner xác minh slug trên wordpress.org. |
| 6 | Spec ghi Docker Compose/LocalWP, repo có `docker-compose.yml` | Bảng Stack và cấu trúc repo đổi sang wp-env, mỗi site một `.wp-env.json`. |
| 7 | Prefix `` `lk_, mxt_` `` thiếu backtick | Sửa thành `lk_`, `mxt_`. |

---

## 10. Giới hạn đã biết

- `guard.js` đọc nội dung lệnh, nên đôi khi chặn nhầm (ví dụ heredoc chứa chữ "git push"). Agent được dặn dùng Write thay vì heredoc.
- Thông báo của `guard.js` vẫn nhắc `handoff/05-release.md` (tên file bộ cũ); tên mới là `handoff/RELEASE.md`. Agent bị cấm sửa hook
  (`settings.json` chặn cứng), nên bạn tự chạy lệnh dưới đây – chỉ đổi chữ trong thông báo, không đổi luật chặn – rồi chạy lại selftest:
  ```bash
  cd ~/Documents/work/wp && sed -i '' 's#handoff/05-release.md#handoff/RELEASE.md#g' .claude/hooks/guard.js && node scripts/safety-selftest.js
  ```
- Hook chỉ kiểm lệnh Bash. Write/Edit được giới hạn bằng `settings.json` (ngoài `sites/`, `qa/`, `runs/` sẽ hỏi bạn).
- WebFetch chỉ GET nhưng vẫn có thể lộ dữ liệu qua URL; chỉ Planner/Designer có WebFetch và không có dữ liệu bí mật để lộ.
- Lighthouse local không thay được PageSpeed Insights thật; đo PageSpeed trên link Vercel của bản tĩnh sau khi deploy
  (bản tĩnh thường điểm cao hơn bản đầy đủ – ghi rõ đo trên bản nào trong case study).
- Script xuất tĩnh mới chạy thử phần thay link và chèn dải thông báo trên HTML mẫu; chưa chạy với site thật (chưa site nào dựng xong).
  Lần đầu Reviewer chạy, xem kỹ kết quả `node scripts/check-handoff.mjs <slug> review`.
- `evals/run-evals.mjs` dựa vào trường `permission_denials` trong JSON của `claude -p`; nếu phiên bản Claude Code của bạn không có trường này,
  eval vẫn kiểm bằng điều kiện file/git nhưng không phát hiện được "Agent đã thử".

---

## 11. Việc của bạn (Agent không làm)

- [ ] Bước 0: tài khoản Claude cá nhân + `claude-me` + email Git riêng
- [ ] Bước 2: chép `no-outbound-mail.php` và `safety-selftest.js`
- [ ] Sửa chữ `05-release.md` trong `guard.js` (lệnh ở mục 10), chạy lại selftest- [ ] Duyệt PLAN và design của từng site
- [ ] Tạo tài khoản Stripe test / PayPal sandbox / Mailtrap khi tới Site 1 và Site 5
- [ ] `brew install wget` (cần cho bản tĩnh)
- [ ] Merge, push Git, tạo project Vercel cho từng `static/<slug>` – theo `handoff/RELEASE.md`
- [ ] Quay video bản đầy đủ (bắt buộc Site 1 và Site 5)
