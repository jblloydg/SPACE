# SPACE — How we communicate
So that nobody has to explain things twice, and so that what you send can be pasted straight into the leader's Claude chat (planner/reviewer) or your own AI.

## 1. Where each kind of message goes
| What | Where | Who reads it |
|---|---|---|
| Quick questions, "I'm blocked", announcements | **Group chat** (use the templates below) | Everyone |
| Finished work ready for the leader (**handover**) | **Group chat** handover note + your team repo `main` | Leader (L) |
| Asking for an API contract change | **GitHub issue** in `SPACE-BE` (template: *Contract change*) | Back-end owner, L |
| Asking for a database/schema change | **GitHub issue** in `SPACE-BE` (template: *Schema change*) | BE-1 |
| Asking for a change to a leader-only file (`composer.json`, `.env.example`, adapters, `CLAUDE.md`, rules) | **GitHub issue** in your team repo (template: *Leader request*) + mention in group chat | L |
| Code review | **Pull Request** in your team repo | Your pair partner |
| What your AI did | **Paste the AI's Report into your PR description** | Partner, then L |

**Response times:** blockers within half a day; PR reviews within 24 hours; L integrates handovers at least once a day during the build.

## 2. Message templates (copy, fill, send)

**Daily update** (group chat, once a day)
```
[UPDATE] <slot> <name> — <date>
Done: …
Next: …
Blocked by: none / …
```

**Blocker / help request**
```
[BLOCKED] <slot> <name>
Task: …
Problem: …
What I tried: …
Need from: <slot or L> · Urgent: yes/no
```

**Handover to L** (when your team `main` has finished, tested work)
```
[HANDOVER] SPACE-FE / SPACE-BE — <module>
Commit: <hash on team main>
What works: …
Contracts touched: docs/api/contracts/<file>.md (or none)
Migrations added: <numbers> (BE only, or none)
INTEGRATION: points left: …
Known issues: …
Tested on: seed data + fake drivers (yes/no)
```

**Contract-only handover** (back end, as soon as a contract is agreed, before coding)
```
[CONTRACT] <module> — docs/api/contracts/<file>.md — commit <hash>
```

**Decision needed from L**
```
[DECISION] <topic>
Options: A) … B) …
My suggestion: …
Needed by: <date/time>
```

## 3. Working with AI (Claude Code, the Claude app, or another AI)
1. **Start every AI session** with: `Follow CLAUDE.md in this repo.` (Claude Code reads it automatically.) Other AIs: paste `docs/planning/SPACE-Master-Prompt-Short.md`, then your block from `docs/planning/SPACE-Member-Prompts.md`.
2. Tell the AI **your slot and task**: `I am <slot>. Task: <what>. Only change the folders my team owns (CLAUDE.md §22).`
3. **End every AI session** by asking: `Give me the Report in the CLAUDE.md §17 format.` Paste that Report into your **PR description**. The leader copies it into the leader's Claude chat for review; no retyping.
4. If the AI suggests changing a rule, a contract, the schema or a leader-only file, **don't do it**: send the matching request (section 1) instead.
5. Never paste `.env` values, keys, passwords or real personal data into any AI.

## 4. Naming conventions (so things are easy to find)
- **Branches:** `feature/<fe|be>-<short-name>` (e.g., `feature/be-join-requests`)
- **Commits:** `[<slot>] <module>: <what>` (e.g., `[BE-1] sections: add code builder`)
- **PR titles:** `[<slot>] <module>: <summary>`
- **Contract files:** `docs/api/contracts/<module>.md` · **Mocks:** `public/assets/mock/<module>/<name>.json`
- **Unfinished connections in code:** `// INTEGRATION: <what to connect>`

## 5. What the leader sends back
- `[INTEGRATED] <date> — merged: … — please merge upstream/dev` → every team runs `git fetch upstream && git merge upstream/dev` on `dev`.
- `[BRIEF-NN] <title>` → a task written with the leader's Claude chat; follow it as written.
- `[REVIEW] <PR/handover> — accepted / changes needed: …`
