# General issues, applies to the whole controller

## Typing: Method parameters are not fully typed
declare(strict_types=1) is missing
Paramaters types are missing
Return value type is missing

## Validation
- Completely misses any validation of input parameters. This creates a lot of potential issues with data integrity, etc.
- Using find() instead of findOrFail() or an exists validation rule

## Structure
All logic and database requests are placed in the controller methods. The controller should only have auth, validation, and other protocol-specific logic. Business logic should be moved out into service or actions, model specific into models.

## Return values
[Optional] No use of a Laravel Resources

# Method by method

## update
All general: logic in the controller, no validation
+
Using update($request->all()) is very dangerous, since it allows updating all fillable or unguarded fields.

## statement
All general: logic in the controller, no validation
+
- account_id and from are concatenated into the SQL string -> SQL injection
- N+1 query problem
- Logging the whole request is not needed
- Returns rows in a non-paginated way. I suspect that some clients may have a lot of positions
- Math uses PHP floats, which will result in amount drift. Proposed solutions are either to calculate the amount in the SQL query or to use BCMath in PHP.

## withdraw
All general: logic in the controller, no validation
+
- It uses $this->paymentProvider, but the controller does not have a constructor with DI for paymentProvider or any other way of creating it
- Same math issue with PHP floats as in the previous method
- It is unclear what happens if $this->paymentProvider->payout fails. Does it return an error code or throw an exception?
- Almost always returns true (except in the exception case)
- If payout does not throw on error, the database balance will still be updated. A negative amount will increase the balance (no validation)
- Concurrent withdrawals and the two-step operation, see below

# Concurrent withdrawals and the two-step operation

## Possible issues
1) The balance is 100, and two requests each withdraw 80. Both call find() and both see 100, so both pass balance >= amount. Both call payout(), and 160 leaves the provider. Each model then does 100 - 80 and save() writes 20. The last save wins, so the stored balance is 20.
2) If ->payout() succeeds and the database update fails, the money is paid but the database is not updated
3) If ->payout() fails and does not throw, we will still update the balance in the database

## Correct ways to avoid this
- Use a transaction with lockForUpdate to update the balance and insert a withdrawal row, then call ->payout() outside the transaction and pass that row id. If payout fails either way (error code or exception), use a compensating transaction to restore the balance in the database. We also need a reconciliation process to catch situations when the payout() call times out and we do not know if the payout really succeeded or not. It compares our withdrawal rows with the provider's payouts in both directions, matched by that id. A balance change alone gives nothing to match.
- Transactional outbox. Probably the best way here. In a single transaction with lockForUpdate, update both the balance and the outbox table. Then a worker takes jobs from the outbox table and performs ->payout() calls. This will also require restoring the balance if payout() still fails in the worker after a few attempts. We need the payout provider to accept the outbox id as an idempotency key.

PS: Almost everything in this file is a sample of how you should not do) I added a sample file code-review-result.php with some fixes. It is not complete because it does not include moving logic into service, outbox worker etc