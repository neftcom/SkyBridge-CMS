-- Schema 44: pause and recurring occurrences in the same durable queue.
ALTER TABLE core_scheduled_operations ADD COLUMN paused INTEGER NOT NULL DEFAULT 0 CHECK(paused IN (0,1) AND (paused=0 OR state='queued'));
ALTER TABLE core_scheduled_operations ADD COLUMN repeat_seconds INTEGER NOT NULL DEFAULT 0 CHECK(repeat_seconds>=0);
ALTER TABLE core_scheduled_operations ADD COLUMN occurrence_at INTEGER CHECK((repeat_seconds=0 AND occurrence_at IS NULL) OR (repeat_seconds>0 AND occurrence_at IS NOT NULL AND occurrence_at>=execute_at AND available_at>=occurrence_at));
ALTER TABLE core_scheduled_operations ADD COLUMN last_result_json TEXT CHECK(last_result_json IS NULL OR (json_valid(last_result_json) AND json_type(last_result_json)='object'));
DROP INDEX core_scheduled_operations_due;
CREATE INDEX core_scheduled_operations_due ON core_scheduled_operations(available_at,created_at,job_id) WHERE state='queued' AND paused=0;
CREATE INDEX core_operation_events_subject ON core_operation_events(subject,revision,kind);
