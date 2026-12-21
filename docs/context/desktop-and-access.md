# Desktop and access

## Who uses what

Hamzah codes with Claude Code on his Windows desktop and drives it from his phone with Remote Control. The project folder is the `k12-custom` folder on his desktop Desktop. Keep it there when you ask for folder access.

Claude Code on the desktop is the coding environment. Cloud sessions are for planning, bulk checks and reviews.

## What needs the desktop

- **WHM (cPanel reseller):** reachable from Hamzah's desktop only. The cloud cannot reach the SSH or WHM ports, so WHM checks run on the desktop.
- **WHM access rights:** the reseller account can use the normal WHM and cPanel APIs. It does not have ConfigServer Firewall (csf) or cPHulk rights. Do not try to change firewall rules.
- **WHM token:** kept in a project file on the project side. Never copy it into this repo, a commit, a PR, or a doc. Use it from the desktop by reading the file where it is stored.
- **Live browser flows:** the desktop browser is for key flows on the live test site (sign-in, the switch into a school, anything that needs a real session). Bulk checks stay in the cloud.

## Permission prompts

When a desktop permission prompt appears, post a short message in the project chat with notify, so it reaches Hamzah's phone. Do not wait for a reply on a prompt that he cannot see.

## Remote Control

Start a Remote Control session when the work must run on the desktop: a build, tests, a script, a command line tool, or a signed-in account. Stop it when the work is done. Starting a session turns off folder access for that thread.

## Connected folder

Hamzah approved the `k12-custom` folder on the desktop. Other folders need a new request. Ask for read access first when you only read.

## Secrets on the desktop

Keep `.env`, the WHM token file, SSH keys and any key files out of the repo. The `.gitignore` already covers `.env`. Check `git status` before each commit. If a secret file shows up, unstage it and tell Hamzah.
