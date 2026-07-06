/**
 * Format a date value as dd/MM/yyyy.
 * Handles both "YYYY-MM-DD" date strings and full ISO datetime strings.
 */
export function formatDate(value) {
  if (!value) return null;
  const str = String(value);

  // Date-only: "YYYY-MM-DD" — parse directly to avoid UTC-to-local shift
  const dateOnly = /^\d{4}-\d{2}-\d{2}$/.exec(str);
  if (dateOnly) {
    const [year, month, day] = str.split('-');
    return `${day}/${month}/${year}`;
  }

  // Datetime or ISO string — parse and format in local time
  const d = new Date(str);
  if (isNaN(d.getTime())) return str;
  const day   = String(d.getDate()).padStart(2, '0');
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const year  = d.getFullYear();
  return `${day}/${month}/${year}`;
}

/**
 * Format a datetime value as dd/MM/yyyy HH:mm.
 */
export function formatDateTime(value) {
  if (!value) return null;
  const d = new Date(String(value));
  if (isNaN(d.getTime())) return String(value);
  const day    = String(d.getDate()).padStart(2, '0');
  const month  = String(d.getMonth() + 1).padStart(2, '0');
  const year   = d.getFullYear();
  const hours  = String(d.getHours()).padStart(2, '0');
  const mins   = String(d.getMinutes()).padStart(2, '0');
  return `${day}/${month}/${year} ${hours}:${mins}`;
}
