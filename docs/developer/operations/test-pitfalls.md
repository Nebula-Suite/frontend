---
title: Test pitfalls
description: "Two traps that make a green test run mean less than it seems: console cleanliness on editable content, and a clean pass that did not run everything."
template: concept
edition: free
related:
  - /storefront/developer/operations/testing-ci/
  - /storefront/developer/operations/phpstan/
---

Both traps below were met in this codebase. Each one makes a passing run look like proof when it is not.

## Asserting console cleanliness on author-controlled content

Several suites assert that a page produces **no console or page errors**. That is a good assertion about
*code*. It stops being one the moment the page renders content an author controls.

**A test that asserts console cleanliness while rendering author-controlled content is asserting on the
content, not on the code.** Anyone can make it fail by editing a CMS page, and the failure will point at the
suite's subject rather than at what changed.

It is not hypothetical. A Nebula `video` component embeds a third-party iframe which emits its own error:
*"Permissions policy violation: compute-pressure is not allowed in this document"*, and one foreign error is
enough to fail an empty-errors assertion. Two live exposures, found 2026-08-13:

* **This repo:** the parity suite's page list includes `/about-us`, a real editable CMS page, and it asserts
  `snap.errors` is empty on every page it captures. An embed added to that page fails parity, looking like a
  skin regression.
* **Nebula-Admin:** `pro-admin-routes.spec.ts` points an `expect(result.errors).toHaveLength(0)` at a real CMS
  page in the editor, whose preview iframe is same-origin by design, so errors from embedded content reach
  the parent page's handler and fail a Pro-route test.

**Both exposures are the same page.** CMS page id 5 is `about-us`, verified, so a merchant adding a video
to About Us fails a *cross-skin parity* test in this repo **and** a *Pro-routes* test in Nebula-Admin. Two
suites, two repositories, two symptoms that look unrelated, one cause.

That collapses the fix from two judgements into one: **stop pointing code tests at a real, editable page.**
Both suites want the same thing, a page that exists and renders, which a fixture page satisfies permanently
and a merchant-editable page satisfies only until someone edits it. Filtering foreign origins out of the error
assertion is the alternative and it is strictly worse: more code, in two places, for a weaker guarantee, and
the test still asserts on content it does not control.

Neither call site is changed here. A fix spanning two repositories is not one to make unilaterally, and the
decision is recorded for the owner rather than taken.

Related: anything seeded on a shared page is shared with every suite that visits it, **including its console
output**. The Nebula suite and the parity suite render the same category URL.

## `0 failed` and `everything ran` are different claims

A passing count and `exit 0` do not establish that the suite ran what you think it did. A spec that fails to
load, a filter that matches nothing, or a project that never started all produce a clean-looking result, and
piping the output through `tail` removes the one line that would have said otherwise.

Check **declared against executed**:

```bash
npx playwright test --list          # Total: N tests in M files
npx playwright test --reporter=list # …and confirm N ran
```

Verified 2026-08-13: the cross-skin config declares 6 tests in 2 files and runs 6; the smoke suite declares 3
and runs 3. A neighbouring suite the same night reported a passing count with `exit 0` while **twenty tests
had not run at all**, the reason was in the part of the output that had been truncated away.

The general form is the same one behind the mock and interceptor cases: **a test that passes whether or not
your change is present is measuring the wrong thing**, and a suite that is green whether or not it ran your
files is the same failure one layer up.

Back to [Testing & CI](/storefront/developer/operations/testing-ci/).
