# Importer picker check

The owner, holding a carton at the rack: *"when filling package details and
entering the importer name, you should be able to type the name and auto
complete suggest the importer."* A `<select>` cannot be typed into, and the
alphabetical dropdown was unusable on a phone.

## Run it

```bash
cd /home/user/spanhaul-code/preview && npm i        # once per machine
cd ../importer-picker
npx vite build --config vite.config.mjs             # bundles the real component
node check.mjs
```

`vite.config.mjs` builds `main.jsx`, which mounts the **real**
`resources/js/Components/ImporterPicker.jsx` — so what is measured is the
component that ships, not a copy of its markup. The bundle is inlined into a
page with the real stylesheet, so the check needs no server and no network.

## What it asserts

| Check | Why it matters |
|---|---|
| typing a name filters the list | the request itself |
| two importers with the same name are both offered, told apart by code, mark and phone | the live system really has two "Joshua Binka" records |
| the shipping mark on the carton finds the importer | the mark is what is printed on the box |
| a customer code, a phone number, a Chinese name all find the importer | any of them can be what the desk has in front of them |
| ↓ ↓ ⏎ chooses without the mouse | the keyboard path, which found a real bug |
| the chosen importer is shown with the fields that identify them | so the wrong one is visible before submitting |
| Change returns to the field and clears the choice | a wrong choice must be correctable |
| no match says so | an empty box looks like a broken control |
| the list stays inside a 390px screen; rows ≥ 40px | used on a phone, one-handed |

Screenshots: `shots/picker-phone.png`, `shots/picker-desktop.png`.

## The bug it found

The first version highlighted the first row as soon as the list opened, so the
first ↓ moved to the **second** row — ↓ ↓ ⏎ picked the first importer when the
operator meant the second. Highlighting now starts empty, ↓ moves to the first
match, and ⏎ with nothing highlighted takes the first.
