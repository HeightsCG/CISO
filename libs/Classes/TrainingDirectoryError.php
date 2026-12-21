<?php
/**
 * A directory call that failed. The message is safe to show staff and to
 * store: it never contains a token, a secret or a response body.
 */
class TrainingDirectoryError extends RuntimeException
{
}
