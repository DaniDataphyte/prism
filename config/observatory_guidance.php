<?php

return [
    'context' => 'The Nigeria Security Incident Monitor documents reported incidents in Nigeria across the Observatory categories. Source articles provide evidence. Each record represents one event. An election connection can apply across categories.',
    'instructions' => <<<'TEXT'
Identify the event, location, people affected and reported outcome. Exclude routine training, endorsements, campaign speeches and foreign events without a reported incident in Nigeria.

Record the election link and physical violence separately. Distinguish an observer who was threatened or attacked from an observer who witnessed harm to someone else. Retain the passage that supports each conclusion.

Link follow-up reports about the same event. Separate distinct events described in one article. Keep the publication date, statement date and incident date distinct.

Support each proposed fact with a source passage. Check related reports for missing or conflicting facts. Preserve estimates and conflicting accounts. Use “Not reported”, “Not applicable” or “Sources disagree” when supported. Record zero only when the source confirms zero. Route unresolved required facts for evidence checking before editorial review.
TEXT,
    'examples' => <<<'TEXT'
Observer threatened at a polling unit. Record the observer as the target and the election link as established. A threat alone leaves physical violence unclear.

Election monitors witness voters being stabbed during voting. Record the voters as the people attacked, the monitors as witnesses, and the election link and physical violence as established.

INEC trains presiding officers in Lagos. Exclude routine training. If the report describes an attack at the training, assess that event separately.

Owerri aircraft crash follow-up. Link the revised toll of four reported deaths to the existing crash. One survivor does not establish an injury count. Seek an earlier source for the crash date; the date of FAAN’s statement describes the statement.
TEXT,
];
