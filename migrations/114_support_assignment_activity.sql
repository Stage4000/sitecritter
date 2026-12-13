-- Saved assignment changes for the agent's cross-queue activity list.
-- No requester details or message bodies are stored here.
CREATE TABLE IF NOT EXISTS support_assignment_events (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    workspace_id BIGINT NOT NULL,
    conversation_id BIGINT NOT NULL,
    assigned_user_id BIGINT NULL,
    actor_user_id BIGINT NOT NULL,
    version BIGINT NOT NULL,
    created_at BIGINT NOT NULL,
    INDEX sc_support_assignment_recipient (workspace_id, assigned_user_id, id),
    INDEX sc_support_assignment_ticket (workspace_id, conversation_id, id)
) ENGINE=InnoDB;
