# Observatory control-panel field inventory

Fields are listed by collection and form section. Required means the checked-in blueprint declares a required validation rule. Import checks are documented separately in the [project brief](README.md).

## boundaries

| Section | Field | Label | Type | Required |
| --- | --- | --- | --- | --- |
| Identity | `title` | Boundary name | text | Yes |
| Identity | `boundary_type` | Boundary type | select | Yes |
| Identity | `code` | Boundary code | text | Yes |
| Identity | `parent_code` | Parent boundary code | text | — |
| Identity | `active` | Active | toggle | — |
| Hierarchy | `state_code` | State code | text | — |
| Hierarchy | `state` | State name | text | — |
| Hierarchy | `lga_code` | LGA code | text | — |
| Hierarchy | `lga` | LGA name | text | — |
| Hierarchy | `ward_code` | Ward code | text | — |
| Hierarchy | `ward` | Ward name | text | — |
| Hierarchy | `center_latitude` | Center latitude | float | — |
| Hierarchy | `center_longitude` | Center longitude | float | — |
| Matching | `aliases` | Aliases and alternate spellings | list | — |
| spatial | `geometry_synced` | Geometry synced to PostGIS | toggle | — |
| spatial | `geometry_status` | Geometry status | select | — |
| source | `source_dataset` | Source dataset | text | — |
| source | `source_record_id` | Source record ID | text | — |
| source | `raw_source` | Raw source payload | yaml | — |

## farmlands

| Section | Field | Label | Type | Required |
| --- | --- | --- | --- | --- |
| main | `title` | Farm name | text | Yes |
| main | `farm_category` | Farm category | text | — |
| main | `farm_type` | Farm type | text | — |
| main | `admin_boundary_selection` | Administrative location | admin_boundary_picker | — |
| main | `state_boundary` | State boundary | hidden | — |
| main | `lga_boundary` | LGA boundary | hidden | — |
| main | `ward_boundary` | Ward boundary | hidden | — |
| main | `state` | State name | hidden | — |
| main | `state_code` | State code | hidden | — |
| main | `lga` | LGA name | hidden | — |
| main | `lga_code` | LGA code | hidden | — |
| main | `ward` | Ward name | hidden | — |
| main | `ward_code` | Ward code | hidden | — |
| main | `latitude` | Latitude | float | Yes |
| main | `longitude` | Longitude | float | Yes |
| main | `source_record_id` | Source record ID | text | — |
| main | `source_dataset` | Source dataset | text | — |
| main | `import_batch_id` | Import batch ID | text | — |
| main | `raw_source` | Raw source payload | yaml | — |

## hospitals

| Section | Field | Label | Type | Required |
| --- | --- | --- | --- | --- |
| main | `title` | Hospital name | text | Yes |
| main | `category` | Category | text | — |
| main | `facility_type` | Facility type | text | — |
| main | `functional_status` | Functional status | text | — |
| main | `admin_boundary_selection` | Administrative location | admin_boundary_picker | — |
| main | `state_boundary` | State boundary | hidden | — |
| main | `lga_boundary` | LGA boundary | hidden | — |
| main | `ward_boundary` | Ward boundary | hidden | — |
| main | `state` | State name | hidden | — |
| main | `state_code` | State code | hidden | — |
| main | `lga` | LGA name | hidden | — |
| main | `lga_code` | LGA code | hidden | — |
| main | `ward` | Ward name | hidden | — |
| main | `ward_code` | Ward code | hidden | — |
| main | `latitude` | Latitude | float | Yes |
| main | `longitude` | Longitude | float | Yes |
| main | `source_record_id` | Source record ID | text | — |
| main | `source_dataset` | Source dataset | text | — |
| main | `import_batch_id` | Import batch ID | text | — |
| main | `raw_source` | Raw source payload | yaml | — |

## incidents

| Section | Field | Label | Type | Required |
| --- | --- | --- | --- | --- |
| Event | `title` | Incident title | text | Yes |
| Event | `event_date` | Event date | date | Yes |
| Event | `event_type` | Cause / incident category | text | Yes |
| Event | `sub_event_type` | Sub-category | text | — |
| Event | `description` | Description | textarea | Yes |
| Event | `duration` | Duration | text | — |
| Location | `admin_boundary_selection` | Administrative location | admin_boundary_picker | Yes |
| Location | `state_boundary` | State boundary | hidden | — |
| Location | `lga_boundary` | LGA boundary | hidden | — |
| Location | `ward_boundary` | Ward boundary | hidden | — |
| Location | `state` | State name | hidden | — |
| Location | `state_code` | State code | hidden | — |
| Location | `lga` | LGA name | hidden | — |
| Location | `lga_code` | LGA code | hidden | — |
| Location | `ward` | Ward name | hidden | — |
| Location | `ward_code` | Ward code | hidden | — |
| Location | `location_name` | Place / location name | text | Yes |
| Location | `latitude` | Latitude | float | — |
| Location | `longitude` | Longitude | float | — |
| Location | `location_accuracy` | Location accuracy | system_value | — |
| Actors and Impact | `actor_1` | Protagonists / actor 1 | text | — |
| Actors and Impact | `actor_2` | Actor 2 | text | — |
| Actors and Impact | `actor_relationship` | Relations | text | — |
| Actors and Impact | `actor_1_type` | Actor 1 type | text | — |
| Actors and Impact | `actor_2_type` | Actor 2 type | text | — |
| Actors and Impact | `fatalities` | Number of deaths / fatalities | integer | Yes |
| Actors and Impact | `injuries` | Injuries | integer | — |
| Generated geocode details | `geocode_status` | Geocode status | hidden | — |
| Generated geocode details | `geocode_method` | Geocode method | hidden | — |
| Generated geocode details | `geocode_query` | Geocode query | hidden | — |
| Generated geocode details | `geocode_confidence` | Geocode confidence | hidden | — |
| Generated geocode details | `geocode_notes` | Geocode notes | hidden | — |
| workflow | `verification_status` | Verification status | select | — |
| workflow | `review_status` | Review status | select | — |
| workflow | `featured` | Featured | toggle | — |
| source | `source_name` | Source name | text | — |
| source | `source_url` | Source URL or citation | text | — |
| source | `source_dataset` | Source dataset | text | — |
| source | `source_record_id` | Source record ID | text | Yes |
| source | `import_batch_id` | Import batch ID | text | — |
| source | `raw_source` | Raw source payload | yaml | — |

## markets

| Section | Field | Label | Type | Required |
| --- | --- | --- | --- | --- |
| main | `title` | Market name | text | Yes |
| main | `market_type` | Market type | text | — |
| main | `market_frequency` | Market frequency | text | — |
| main | `admin_boundary_selection` | Administrative location | admin_boundary_picker | — |
| main | `state_boundary` | State boundary | hidden | — |
| main | `lga_boundary` | LGA boundary | hidden | — |
| main | `ward_boundary` | Ward boundary | hidden | — |
| main | `state` | State name | hidden | — |
| main | `state_code` | State code | hidden | — |
| main | `lga` | LGA name | hidden | — |
| main | `lga_code` | LGA code | hidden | — |
| main | `ward` | Ward name | hidden | — |
| main | `ward_code` | Ward code | hidden | — |
| main | `latitude` | Latitude | float | Yes |
| main | `longitude` | Longitude | float | Yes |
| main | `source_record_id` | Source record ID | text | — |
| main | `source_dataset` | Source dataset | text | — |
| main | `import_batch_id` | Import batch ID | text | — |
| main | `raw_source` | Raw source payload | yaml | — |

## pages

| Section | Field | Label | Type | Required |
| --- | --- | --- | --- | --- |
| main | `title` | Title | text | Yes |
| main | `content` | Content | markdown | — |
| main | `template` | Template | template | — |

## police_stations

| Section | Field | Label | Type | Required |
| --- | --- | --- | --- | --- |
| main | `title` | Police station name | text | Yes |
| main | `admin_boundary_selection` | Administrative location | admin_boundary_picker | — |
| main | `state_boundary` | State boundary | hidden | — |
| main | `lga_boundary` | LGA boundary | hidden | — |
| main | `ward_boundary` | Ward boundary | hidden | — |
| main | `state` | State name | hidden | — |
| main | `state_code` | State code | hidden | — |
| main | `lga` | LGA name | hidden | — |
| main | `lga_code` | LGA code | hidden | — |
| main | `ward` | Ward name | hidden | — |
| main | `ward_code` | Ward code | hidden | — |
| main | `latitude` | Latitude | float | Yes |
| main | `longitude` | Longitude | float | Yes |
| main | `source_record_id` | Source record ID | text | — |
| main | `source_dataset` | Source dataset | text | — |
| main | `import_batch_id` | Import batch ID | text | — |
| main | `raw_source` | Raw source payload | yaml | — |

## spatial_sync_batches

| Section | Field | Label | Type | Required |
| --- | --- | --- | --- | --- |
| System-generated log | `title` | Log title | text | Yes |
| System-generated log | `batch_type` | Import action | select | — |
| System-generated log | `status` | Status | select | — |
| System-generated log | `started_at` | Started at | date | — |
| System-generated log | `completed_at` | Completed at | date | — |
| System-generated log | `source_path` | Source file/path | text | — |
| System-generated log | `records_total` | Records processed | integer | — |
| System-generated log | `records_succeeded` | Records succeeded | integer | — |
| System-generated log | `records_failed` | Records failed | integer | — |
| System-generated log | `notes` | Notes | textarea | — |
| System-generated log | `metadata` | Metadata | yaml | — |
