# Moderator role operations

Moderator assignment is an out-of-band database operation for an authorized
database operator. The application has no moderator assignment endpoint, and
all accounts remain `user` unless an operator explicitly changes the role.

Before making a change:

1. Use the approved environment and database credentials through the normal
   secret-management process. Do not put credentials in this document or in
   shell history.
2. Confirm the selected database is the intended target with
   `SELECT DATABASE();`.
3. Confirm the target user by a uniquely verified account identifier and
   inspect the current role.
4. Perform the update in a transaction and verify the resulting row before
   committing. Record the approved operator/change reference according to
   operational policy.

Promotion, substituting the verified numeric user ID:

```sql
START TRANSACTION;

SELECT id, role
FROM users
WHERE id = <verified_user_id>
FOR UPDATE;

UPDATE users
SET role = 'moderator',
    updated_at = CURRENT_TIMESTAMP
WHERE id = <verified_user_id>
  AND role = 'user';

SELECT id, role
FROM users
WHERE id = <verified_user_id>;

COMMIT;
```

Demotion uses the same procedure with `SET role = 'user'` and the predicate
`AND role = 'moderator'`. If the selected database or user is not exactly the
approved target, or the update affects an unexpected number of rows, issue
`ROLLBACK` instead of `COMMIT`.

The application intentionally provides no endpoint or interface for changing
roles. Moderator status must never be supplied by a user-facing request.
