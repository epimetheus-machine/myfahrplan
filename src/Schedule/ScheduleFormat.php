<?php

namespace App\Schedule;

enum ScheduleFormat: string
{
    /** frab schedule.xml, also exported by pretalx and Pentabarf (e.g. FOSDEM). */
    case Xml = 'xml';
    /** c3voc schedule.json, also exported by frab and pretalx. */
    case Json = 'json';
    /** c3voc schedule.v2.json, e.g. from the Congress hub: talks may have no room yet. */
    case JsonV2 = 'json2';

    /** iCalendar with one event per talk, e.g. from Indico. */
    case Ics = 'ics';
}
