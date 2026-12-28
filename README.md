# EN Application Resume

WordPress plugin for Gravity Forms Conversational Forms. When an applicant moves past the email question, it emails them a link to finish their application later, on any device. They return through a sign-in link that expires after 15 minutes.

Built for a nanny agency's two sites, which run the same code; everything site-specific is a setting.

## How it works

1. **Auto-save.** GP Advanced Save & Continue saves the draft as the applicant answers. This plugin adds the current question's position to each save, so a resumed application opens on the right question.
2. **Resume email.** When the applicant moves past the email question, the plugin emails them once: "Your application is saved", with a link to `/continue-application/?k=…`. It doesn't resend if they go back and continue with the same address. If they change the address, the old link stops working and the new address gets the email.
3. **Spam checks before sending.** A Gravity Forms Zero Spam token, the Gravity Forms honeypot, a check that the email domain can receive mail, and rate limits per address, per IP and per site.
4. **Sign-in.** The `?k=` page offers to email a sign-in link to the stored address (it never takes a typed address). The sign-in link signs that browser in and opens the draft. It stays valid for 15 minutes rather than being single-use, so an email security scanner opening it first doesn't break it. Asking for a new link replaces the old one.
5. **No sharing raw draft links.** "Disable Sharing Drafts" is on, so a `?gf_token=` link only opens the draft in a browser that came through the sign-in link.
6. **Shared computers.** When a saved draft loads, a "Not you? Start a new application" link clears it from that browser.
7. **Cleanup.** On submission, the draft's links stop working. A daily job marks links for expired drafts and deletes old records after 90 days. Only hashes of the keys are stored.

The emailed keys are 32 random bytes; the database stores their SHA-256 hashes. Pages that change anything (sending an email, "Not you?") need a button press with a nonce, because email scanners open links.

## Requirements

- Gravity Forms with Conversational Forms
- GP Advanced Save & Continue, with auto-save on for the form. It's a Gravity Wiz Perk, so it also needs Gravity Wiz's Spellbook (or Gravity Perks) plugin active.
- Gravity Forms Zero Spam, enabled on the form

## Setup on a site

1. Install the plugin folder as `wp-content/plugins/en-application-resume/` and activate it.
2. Go to **Settings > Permalinks** and click Save once, so `/continue-application/` works.
3. For each form: **Form Settings > Application Resume**
   - Turn on **Enable for this form**. Saving also turns on "Disable Sharing Drafts" and "Hide Save and Continue Link" in Advanced Save & Continue. While it's on, the plugin also turns off Advanced Save & Continue's "save your progress?" prompt for that form (there's no setting for it, only a filter).
   - **Email field:** the email question.
   - **Name used in emails:** what applicants see, e.g. "Nanny application". The internal form title is never used.
   - **Reply-to email:** where replies to the resume emails go.
   - The **Setup check** at the bottom lists anything still missing.
4. Ask the host to exclude the form page and `/continue-application/` from page caching.

## Per-site values (not hard-coded)

| What | Where it comes from |
|---|---|
| Logo in emails and on the resume page | The site's Divi logo (Theme Options), else the theme's custom logo |
| Site name in emails | Settings > General > Site Title |
| Favicon on the resume page | Settings > General > Site Icon |
| Form page | Conversational Forms settings for the form |
| Email name, reply-to, email field | Form Settings > Application Resume |
| Draft lifetime | Gravity Forms (30 days by default) |

## Installing and updating (WP-CLI)

Each server keeps a private clone of this repo outside the web folder and installs tagged versions from it. No `.git` folder ends up in the site.

First time on a server (it needs a deploy key on this repo):

```bash
git clone git@github.com:saltlucas/en-application-resume.git ~/private/en-application-resume
cd ~/private/en-application-resume
WP_PATH=/path/to/site ./deploy.sh v0.1.0
wp plugin activate en-application-resume --path=/path/to/site
```

To release a new version:

1. Change the code and bump the version in both places in `en-application-resume.php` (the `Version:` header and `EN_RESUME_VERSION`).
2. Commit, tag and push: `git tag v0.1.1 && git push && git push --tags`
3. On each server: `./deploy.sh v0.1.1`

`deploy.sh` builds a zip of that tag with the right folder name and runs `wp plugin install --force`, so the plugin is replaced in place and stays active. It refuses to run if the tag and the plugin's version don't match. To roll back, deploy the previous tag.

After updating GP Advanced Save & Continue or Conversational Forms, retest the flow: start an application, get the email, sign in from another browser. `includes/class-gpasc.php` and `assets/en-resume.js` rely on their internals.

