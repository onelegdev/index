# Design notes

Notes for working on `onelegdev/index`, not for its users. The whole folder is `export-ignore`, so it never ships in the Composer package, and it sits outside `docs/`, so Index never renders it.

| File | What it holds | Changes |
|---|---|---|
| [design.md](design.md) | Why the package is shaped as it is: comparable tools, hosting setups, render pipeline, versions, live code, kits, delivery, search. Section numbers (§1–§13) are those of the old `PLAN.md`. | Rarely |
| [decisions.md](decisions.md) | Milestones M0–M7 with their *Done when* criteria and *Shipped* notes, decisions D1–D6, settled risks. | When a milestone or decision lands |
| [todo.md](todo.md) | Open work, open decisions and things still to check. | Often |
| [release-notes-v0.1.0.md](release-notes-v0.1.0.md) | The text for the v0.1.0 GitHub release, which `update-changelog` copies into `CHANGELOG.md`. | Until v0.1.0 is released |
| [reviews/](reviews/) | Finished code and test reviews, named by date. Review numbers such as "7.4" in test comments and PRs point into the code review. | Never; add a new file per review |

How a feature works for readers belongs in `docs/`. When a note here and a docs page disagree, the docs page describes the code and the note needs fixing.
