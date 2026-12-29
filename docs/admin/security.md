# Security Guide

This guide covers security features and best practices for FormVox administrators.

## Access Control

### Nextcloud Permissions

FormVox respects Nextcloud's permission system:

| Permission | Can View | Can Edit | Can Share | Can Delete |
|------------|----------|----------|-----------|------------|
| Read | Yes | No | No | No |
| Edit | Yes | Yes | No | No |
| Share | Yes | Yes | Yes | No |
| Delete | Yes | Yes | Yes | Yes |

### File-Based Security

Since forms are files:
- Standard Nextcloud file permissions apply
- Encryption (including E2E) is supported
- Sharing follows file sharing rules

### Form-Level Permissions

Within FormVox:
- **View results** - Who can see responses
- **Edit form** - Who can modify questions
- **Manage sharing** - Who can change access

## Public Form Security

### Password Protection

Add a password to public forms:

1. Open form settings → Sharing
2. Enable **Password protection**
3. Set a strong password
4. Share password separately from the link

**Best practices:**
- Use unique passwords per form
- Change passwords periodically
- Don't include password in the same message as the link

### Who may create a public link

Since 1.6.0, FormVox follows Nextcloud's settings for public links, the same settings as
for a public share in Files. Only someone whom Nextcloud allows to create link shares can
create a form's response link, or replace it with a new one. Under **Administration
settings → Sharing**, that takes:

- **Allow users to share via link and emails** switched on;
- the person not in a group under **Exclude groups from creating link shares**;
- under **Limit sharing based on groups**: the person not in an excluded group, or, with
  an allow list, in an allowed group.

Otherwise **Create response link** answers *Public links are not allowed*, and **Replace
with a new link** fails. Before 1.6.0, FormVox did not check these settings, so the
message can appear for the first time after the update.

FormVox looks only at the person who creates or replaces the link, not at the
respondents. To keep public links closed for most accounts, allow them only for the
groups that manage forms. This also applies to forms that ask respondents to log in, or
that restrict the link to users or groups: respondents reach those through the response
link as well.

The configuration presets (`config_preset`) do not change these settings. To read them
on the command line:

```bash
occ config:app:get core shareapi_allow_links
occ config:app:get core shareapi_allow_links_exclude_groups
occ config:app:get core shareapi_exclude_groups
occ config:app:get core shareapi_exclude_groups_list
```

An empty result means the default: link shares allowed, and no groups excluded.

### Link passwords required by Nextcloud

Since 1.6.0, FormVox follows Nextcloud's rules for passwords on public links, the
same rules as for a public share in Files:

- **Enforce password protection** under **Administration settings → Sharing**: when it
  is on, a new response link gets a generated password, shown once to the person who
  creates the link, and the password cannot be removed. Links created before the
  setting was switched on keep working as they are, without a password, until someone
  sets one.
- **Password policy:** a password someone sets must pass Nextcloud's password policy
  for shares (the Password policy app, `password_policy`), and a generated one comes
  from that app when it is enabled.
- **Always ask for a password** is not used by FormVox: without enforcement, the
  password on a form's link stays optional.

This also applies to forms that ask respondents to log in, or that restrict the link
to users or groups. Respondents then log in and enter the password as well.

#### On by default with a configuration preset

On Nextcloud 32 and later, the presets School, University, Hosting company, Small
organization, Big organization and Large organization (`config_preset` 4 to 9 in
`config.php`) switch **Enforce password protection** on, unless an administrator has
set it explicitly.
**Always ask for a password** stays off, so the settings page shows **Enforce password
protection** as on but greyed out.

To switch enforcement off:

1. Go to **Administration settings → Sharing**
2. Switch on **Always ask for a password**; the switch below it can only be changed then
3. Switch off **Enforce password protection**
4. Switch **Always ask for a password** off again if you do not want it for Files

This changes the rule for every public link on your Nextcloud, not only for FormVox.

#### Excluding groups

To keep enforcement for most users but not for the people who manage forms, add their
groups under **Exclude groups from password requirements**. FormVox looks at the groups
of the person who creates or changes the link, not at the respondents. The field
appears only when `config.php` contains:

```php
'sharing.allow_disabled_password_enforcement_groups' => true,
```

and, like the switch above it, can only be changed while **Always ask for a password**
is on.

### Expiration Dates

Set automatic expiration:

1. Open form settings → Sharing
2. Enable **Expiration date**
3. Choose date and time

After expiration:
- Link returns an error
- Existing responses are preserved
- Reactivate by removing or extending the date

### Access Restrictions

Limit who can access public forms:

1. Enable **Restrict access**
2. Select allowed users/groups
3. Users must log in to submit

Use cases:
- Internal surveys with public-style URL
- Department-specific forms

## Rate Limiting

Protect against spam and abuse.

### Submission Rate Limits

The same limits hold for every form; a form has no setting of its own:
- **Per network:** Nextcloud's rate limiter takes at most 25,000 submits an hour from one network, which is one IPv4
  address or one IPv6 /56, signed in or not. File uploads: 2,500 an hour per network.
- **Respondents who are not signed in** solve a proof-of-work puzzle (ALTCHA) in their browser for each submit. Each
  browser does its own work, so many people behind one school network do not block each other. The puzzle gets
  harder for a form that gets more than 1,500 submits an hour, and again above 10,000.
- **Signed-in respondents** solve no puzzle. Where they type an address for their confirmation other than their
  account's own, each submit also counts towards 25,000 an hour per account.

### Configuration

The limits work through Nextcloud's rate limiting, which is on unless `ratelimit.protection.enabled` is `false` in
`config.php`. It counts in Redis when that is Nextcloud's distributed memory cache, otherwise in the database. An
administrator can change the per-network number for submits with `ratelimit_overwrite` for the route
`formvox.public.submit`; the per-account number stays 25,000.

### Blocked Requests

Above a limit Nextcloud answers `429` and nothing is stored; the form says "Failed to submit response" and the
respondent can try again later. A submit without a valid puzzle answer is refused with "Challenge verification failed.
Please refresh the page."

### Refused submissions in the log

To find out why respondents are turned away, FormVox can write one line at debug level for each public submission or
upload that is refused for good: the form's file id and the reason code `form_not_open`, `form_closed`, `form_full`,
`already_answered` or `forbidden`. A wrong answer, a refused file, a missing link password, a failed anti-spam check, a
session that ended (`login_required`) and a rate limit get no line, as an accepted answer often follows those within a
minute and could be matched to it by time. An accepted submission is never logged, and FormVox puts no answers, response ids, keys or
e-mail addresses in the line. Nextcloud adds the address, browser, account, time and the request's URL, which holds
the link's share token.

The line is only written at log level debug. Turn it on for FormVox alone, and only briefly while you look into a
problem, by adding to `config.php`:

```php
'log.condition' => [
    'apps' => ['formvox'],
],
```

Remove it again afterwards. **Never set the whole of Nextcloud to debug** (`loglevel` 0) for this: Nextcloud's own
debug messages, such as stack traces of database reads, then contain the answers, the response id and the account key
next to the account and address.

## One Answer per Person

With **Allow multiple submissions** off, what counts as one person depends on whether respondents sign in:

| Form | A second answer |
|------|-----------------|
| Anonymous, without login | The server does not recognise a repeat and keeps nothing of the network or browser. After an answer the browser remembers that it answered this form: only the form and the day, in the browser's local storage, never sent to the server. Opened again in that browser, the form says *You have already filled in this form in this browser.* with a button **Send another answer**. Another browser, a private window or cleared site data shows the form as usual. Browsers keep an embedded form's storage per site that embeds it, so a form answered through the link and opened again on a page that embeds it (or the other way round) shows the form. |
| Anonymous, with **Require login to respond** or restricted to users or groups | One answer per account. FormVox records that an account answered as a keyed value (an HMAC of the form and the account, with the server's `secret`) in a separate list that holds only the form and that value, with no response and no time. The answer itself holds nothing that points at the account. |
| Not anonymous | One answer per account; the response records who answered. |

The list lives in the table `formvox_keys`, as rows of kind `a` with rid `-` and created `0`, next to the form's other
keys; look there for an audit or a data request. The value is the HMAC, or its hash where it is longer than the
column, so it names no account by itself. The list is also kept when several answers are allowed, so a form that stops
allowing them knows who answered.
Deleting one response does not let its account answer again, as the list cannot tell which value was theirs; deleting
all responses lets everyone answer again.

What lies outside FormVox can still tell when someone answered, and so tie an account to an answer: the database's
own row order and transaction records (such as SQLite's row ids or PostgreSQL's), backups, and the web server's access
log. Keep those as short as you need them on forms where anonymity matters.

### Before 1.6.1

Until 1.6.1 an anonymous form without login recognised a repeat by a keyed value of the network address and browser
(User-Agent). Behind one company or school address with the same browser everyone after the first was refused
([#176](https://github.com/nextcloud/formvox/issues/176)). That check is gone; the values it stored stay with the old
responses, and nothing reads them any more.

An anonymous form with login kept the account's keyed value next to each answer. Answers given before 1.6.1 keep it
there: someone with the database and `config.php` can still work out which account gave such an answer. The value still
counts, so those respondents stay recognised. Deleting such an answer removes its value too, so that account may answer
again, as before; deleting all responses of the form removes them all.

## Data Protection

### Response Data

Form responses contain potentially sensitive data:

**Recommendations:**
- Collect only necessary information
- Inform respondents about data usage
- Set appropriate access permissions
- Delete old responses regularly

### GDPR Compliance

For EU compliance:

1. **Privacy notice** - Add description explaining data usage
2. **Consent** - Include a consent checkbox if required
3. **Data export** - Users can request their data
4. **Deletion** - Delete responses when no longer needed

### Data Retention

Implement a retention policy:
1. Export and archive old responses
2. Delete responses from active forms
3. Document your retention period

## Encryption

### Server-Side Encryption

FormVox's `.fvform` file works with Nextcloud's server-side encryption: it is encrypted at rest like any other file,
transparently to users, under the standard file encryption settings.

Since 1.6.0, a form's responses and secrets (link token, link password hash, API keys, webhook secrets) live in the
database, and respondents' uploads, branding images, the ODT template and kept PDFs live in FormVox's app data,
outside any user's files. **Neither is covered by Nextcloud's server-side file encryption.** The `.fvform` file itself
still only holds the form definition, so there is little left in it for file encryption to protect.

The secrets kept in the database are sealed with Nextcloud's own encryption key (`FormSecrets`, using `ICrypto`)
before they are written, so reading the database directly does not expose them in plain text; that protection does not
extend to responses or to the files in app data.

### End-to-End Encryption

FormVox is compatible with E2E encryption:
- Forms can be stored in E2E folders
- Content encrypted on client
- Server cannot read form data

**Note:** Public links don't work with E2E encrypted forms. Since the form's responses and secrets no longer travel
with the file, this applies to the form definition only.

## Nextcloud's Own File Lock

FormVox keeps one lock of its own per form (a database row or cache key, with a two-minute hold) so only one writer
touches a form at a time; `occ formvox:unlock <fileId>` frees that lock by hand when its holder was killed.

Separately, whenever FormVox writes to the `.fvform` file itself, Nextcloud takes its own file lock, in Redis or in
the database. If PHP is killed in the middle of that file write, Nextcloud's lock can stay in place until it expires,
which depends on the `filelocking.ttl` setting in `config.php` (default: 3600 seconds, i.e. one hour). Until then, the
editor reports the form as busy, and `occ formvox:unlock` does not help: it only frees FormVox's own lock, not
Nextcloud's file lock.

If this happens, an administrator can either wait for Nextcloud's lock to expire on its own, or lower
`filelocking.ttl` in `config.php` (it applies to file locks across all of Nextcloud, not just FormVox) and restart
PHP-FPM/the web server for the new value to take effect.

## Audit Logging

### In Nextcloud's audit log

With Nextcloud's **Auditing / Logging** app (`admin_audit`) enabled, FormVox writes a line to the audit log
(`audit.log` in the data directory, unless `logfile_audit` in `config.php` says otherwise) when someone:

- creates or deletes an API key of a form;
- creates a webhook, changes its URL, turns it on or off, or deletes it;
- creates or revokes a form's public link, sets or removes its password, or replaces it with a new link;
- deletes all responses of a form, with how many there were;
- saves the embed domains, the Microsoft Forms import settings, telemetry or the license key;
- turns the PDF with the confirmation email for anonymous respondents on or off, or loading external images.

Each line names the account that did it and, for a form, its file id. Secrets never go in: no API key, webhook
secret, link password, share token, client secret or license key, and of a webhook URL only its host. Deleting a
single response and users connecting their own Microsoft account get no line.

Nextcloud writes the audit log at log level info, so at the default `loglevel` of 2 the file stays empty. Either set
`loglevel` in `config.php` to 1 (info), which also makes `nextcloud.log` more verbose, or keep it and let only the
audit log through, as Nextcloud's admin manual suggests:

```php
'log.condition' => [
    'apps' => ['admin_audit'],
],
```

This raises the level for messages of the `admin_audit` app only; the rest of `nextcloud.log` stays at its level. If
`config.php` already has a `log.condition`, add `admin_audit` to its `apps` list.

A setting changed with `occ config:app:set` does not pass FormVox: Nextcloud's audit log then holds the command as
typed, value included, so set the license key in the administration settings instead.

### What's Logged

The audit log lines above are all that FormVox itself records about what people do. Besides them:

- A form is a file, so creating, changing and deleting one are file actions, which Nextcloud's audit log records
  itself, as for any file. Sharing a form is a Nextcloud share, which it records too.
- A wrong link password gets no line; it counts towards Nextcloud's brute-force protection, which slows down further
  tries from that address.
- In `nextcloud.log` FormVox writes errors and warnings, and at debug level the refused submissions described under
  [Refused submissions in the log](#refused-submissions-in-the-log).

### Viewing Logs

FormVox's lines in the audit log, and its messages in Nextcloud's log file:
```bash
grep '/apps/formvox/' /path/to/nextcloud/data/audit.log
tail -f /path/to/nextcloud/data/nextcloud.log | grep formvox
```

## Security Best Practices

### For Administrators

1. **Keep updated** - Install FormVox updates promptly
2. **Review permissions** - Audit form access regularly
3. **Monitor usage** - Check for unusual activity
4. **Enable HTTPS** - Always use encrypted connections
5. **Strong passwords** - Enforce password policies
6. **External images** - Leave *Allow loading external images* off unless forms need images hosted elsewhere; see [Configuration](configuration.md#external-images)

### For Form Creators

1. **Minimal data** - Only collect what you need
2. **Appropriate sharing** - Don't over-share forms
3. **Password protection** - Use for sensitive forms
4. **Expiration dates** - Set for temporary forms
5. **Review responses** - Delete when no longer needed

### For Public Forms

1. **Rate limiting** - Leave Nextcloud's rate limiting on (the default)
2. **Expiration** - Set reasonable timeframes
3. **Passwords** - Use for sensitive content
4. **Anti-spam puzzle** - Always on for respondents who are not signed in; nothing to set

## Incident Response

### Suspected Data Breach

If you suspect unauthorized access:

1. **Disable sharing** - Remove public links immediately
2. **Review logs** - Check for suspicious activity
3. **Export data** - Save a copy for investigation
4. **Notify** - Inform affected users if required
5. **Reset** - Change passwords, review permissions

### Spam/Abuse

If a form is being abused:

1. **Lower the limit** - Set a lower per-network number for `formvox.public.submit` with `ratelimit_overwrite`
2. **Add password** - Require authentication
3. **Restrict access** - Limit to known users
4. **Delete spam** - Remove unwanted responses
5. **Disable temporarily** - If needed

## Next Steps

- Review [Configuration](configuration.md) options
- Check [API security](../architecture/api-reference.md)
- Read [Architecture overview](../architecture/overview.md)
