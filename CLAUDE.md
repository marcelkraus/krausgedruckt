# krausgedruckt

The business website of krausgedruckt, Marcel Kraus's 3D printing, at https://www.krausgedruckt.de: the services, the blog, the FAQ, a contact form and the print-order assistant. German only, German URLs.

@CODING_STANDARDS.md

Local development runs under ddev: PHP, Composer and npm run through `ddev exec`, and a file changed on the host reaches the container with a delay that `ddev mutagen sync` waits out.

A push to `main` runs the quality gates and, once they pass, rolls the site out; a pull request runs the gates alone.

An idea not yet picked up goes into `.scratch/idea-workshop.md`.

## Agent skills

### Issue tracker

Issues and specs live as local markdown files under `.scratch/`; none of them go to GitHub. See `docs/agents/issue-tracker.md`.

### Triage labels

The five canonical roles, each label equal to its name. See `docs/agents/triage-labels.md`.

### Domain docs

Single-context: one `GLOSSARY.md` and `docs/adr/` at the repository root. See `docs/agents/domain.md`.
