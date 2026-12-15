-- Ticket views: the installer creates five shared views (Default, On-Site, Assigned to me, All Unresolved, Remote); the demo
-- adds four more so the Ticket Views column has something to show. The query is the Tickets list's own filter string.
-- Safe to run again.
INSERT INTO ticket_saved_views (ticket_saved_view_name, ticket_saved_view_icon, ticket_saved_view_query, ticket_saved_view_user_id, ticket_saved_view_order)
SELECT x.n, x.i, x.q, 0, x.o
FROM (
  SELECT 'High priority' AS n, 'fa-fire-alt' AS i, 'priority[]=High&priority[]=Critical&status=Open' AS q, 5 AS o
  UNION ALL SELECT 'Overdue', 'fa-clock', 'overdue=1&status=Open', 6
  UNION ALL SELECT 'Unassigned', 'fa-user-slash', 'assigned=unassigned&status=Open', 7
  UNION ALL SELECT 'Billable, not yet invoiced', 'fa-dollar-sign', 'billable=1&unbilled=1', 8
) x
WHERE NOT EXISTS (SELECT 1 FROM ticket_saved_views v WHERE v.ticket_saved_view_name = x.n AND v.ticket_saved_view_user_id = 0);
