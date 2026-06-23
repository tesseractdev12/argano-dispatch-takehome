---
name: grill-me
description: A relentless interview to stress-test a plan or design before building it. Use before starting one of the take-home features when the spec is fuzzy and the design has open forks (ID format, scheduling semantics, search behavior, whether readable IDs replace share tokens).
disable-model-invocation: true
---

# Grill me

Interview me relentlessly about every aspect of this plan until we reach a shared
understanding. Walk down each branch of the design tree, resolving dependencies
between decisions one at a time. For each question, give your recommended answer.

Ask the questions **one at a time**, waiting for my answer before the next — asking
several at once is bewildering.

If a question can be answered by reading the codebase (`public/`, `lib/`,
`schema.sql`, `CLAUDE.md`, `README.md`), explore the code and answer it yourself
instead of asking me.

In this repo the highest-value things to grill on are the deliberately fuzzy calls:
the readable-ID format and whether it replaces or sits alongside share tokens;
scheduling semantics (timezone, the boundary at the publish moment, what recipients
see before it); what "search" means (exact / prefix / substring / ranked); and how
the three features interact. Push on collisions, guessability, and migrations.
