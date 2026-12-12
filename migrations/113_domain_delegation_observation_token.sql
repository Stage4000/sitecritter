-- Internal ordering only: an in-progress check does not change saved DNS results.
ALTER TABLE domains ADD COLUMN delegation_observation_token CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL;
