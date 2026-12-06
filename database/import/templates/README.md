# Data-gathering templates

Fill these in while walking the IT rooms and copying the posted class schedule,
then load them with `php database/import.php`.

## rooms_template.csv — one row per room
| column | example | notes |
|---|---|---|
| code | RM-101 | short, unique; what appears on schedules |
| name | Room 101 | |
| building | IT Building | |
| floor | 1 | number: 0 = ground floor |
| capacity | 40 | seats (or working PCs for labs) |
| room_type | CLASSROOM / LABORATORY | (LECTURE / LAB also accepted) |
| photo_files | rm-101_front.jpg;rm-101_back.jpg | `;`-separated file names; put the photos in `public/uploads/rooms/` |
| notes | Has projector | aircon, TV, broken PCs, etc. |

Photo tips: landscape, one wide shot from the door + one from the front, name files `<code>_<view>.jpg`.

## schedule_template.csv — one row per class meeting (per day)
A subject that meets Mon and Wed = two rows. Copy exactly what the posted schedule says.

| column | example | notes |
|---|---|---|
| school_year | 2026-2027 | term must already exist |
| semester | FIRST / SECOND / SUMMER | |
| section_code | IT1X / ITBAN3X | |
| year_level | 1–4 | |
| pre_elective | BAN | blank for 1st/2nd year |
| letter | A | |
| subject_code, subject_title, units | IT 101, Introduction to Computing, 3 | |
| day | Mon, Tue, Wed, Thu, Fri, Sat (or M, T, W, Th, F, Sa) | |
| start_time, end_time | 08:00, 10:00 | 24-hour |
| room_code | RM-101 | must match rooms_template |
| slot_type | LEC / LAB | |
| teacher_email | (optional) | leave blank; teachers claim offerings in the app |

```bash
php database/import.php rooms    database/import/templates/rooms_template.csv
php database/import.php schedule database/import/templates/schedule_template.csv
```
Both imports are safe to re-run: existing rooms/sections/subjects/offerings are updated, not duplicated.
