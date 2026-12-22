START TRANSACTION;
CREATE TEMPORARY TABLE poloni_events (kind varchar(40), ev varchar(100), tpl int, PRIMARY KEY(kind,ev)) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO poloni_events VALUES
('Ticket','new',4),
('Ticket','update',4),
('Ticket','closed',4),
('Ticket','solved',4),
('Ticket','delete',4),
('Ticket','add_followup',4),
('Ticket','update_followup',4),
('Ticket','delete_followup',4),
('Ticket','add_task',4),
('Ticket','update_task',4),
('Ticket','delete_task',4),
('Ticket','add_document',4),
('Ticket','rejectsolution',4),
('Ticket','replysatisfaction',4),
('Ticket','validation',4),
('Ticket','validation_answer',4),
('Ticket','pendingreason_add',4),
('Ticket','pendingreason_del',4),
('Ticket','pendingreason_resolve',4),
('Ticket','requester_user',4),
('Ticket','remove_requester_user',4),
('Ticket','requester_group',4),
('Ticket','remove_requester_group',4),
('Ticket','observer_user',4),
('Ticket','remove_observer_user',4),
('Ticket','observer_group',4),
('Ticket','remove_observer_group',4),
('Ticket','assign_user',4),
('Ticket','remove_assign_user',4),
('Ticket','assign_group',4),
('Ticket','remove_assign_group',4),
('Ticket','assign_supplier',4),
('Ticket','remove_assign_supplier',4),
('Project','new',21),
('Project','update',21),
('Project','delete',21),
('ProjectTask','new',22),
('ProjectTask','update',22),
('ProjectTask','delete',22),
('ProjectTask','assign',22);
INSERT INTO glpi_notifications(name,entities_id,itemtype,event,is_recursive,is_active,date_mod,date_creation,allow_response,attach_documents)
SELECT CONCAT('Poloni - ',e.kind,' - ',e.ev),0,e.kind,e.ev,1,1,NOW(),NOW(),0,0
FROM poloni_events e WHERE NOT EXISTS (SELECT 1 FROM glpi_notifications n WHERE n.itemtype=e.kind AND n.event=e.ev AND n.entities_id=0);
UPDATE glpi_notifications n JOIN poloni_events e ON e.kind=n.itemtype AND e.ev=n.event
SET n.is_active=1,n.is_recursive=1,n.date_mod=NOW() WHERE n.entities_id=0 AND (n.is_active=0 OR n.is_recursive=0);
INSERT INTO glpi_notifications_notificationtemplates(notifications_id,mode,notificationtemplates_id)
SELECT n.id,'mailing',e.tpl FROM glpi_notifications n JOIN poloni_events e ON e.kind=n.itemtype AND e.ev=n.event
WHERE n.entities_id=0 AND NOT EXISTS (SELECT 1 FROM glpi_notifications_notificationtemplates m WHERE m.notifications_id=n.id AND m.mode='mailing');
CREATE TEMPORARY TABLE poloni_targets(kind varchar(40), actor int) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT INTO poloni_targets VALUES ('Ticket',2),('Ticket',3),('Ticket',9),('Ticket',13),('Ticket',20),('Ticket',21),('Project',27),('Project',28),('Project',31),('Project',32),('ProjectTask',31),('ProjectTask',32);
INSERT INTO glpi_notificationtargets(notifications_id,type,items_id,is_exclusion)
SELECT n.id,1,t.actor,0 FROM glpi_notifications n JOIN poloni_events e ON e.kind=n.itemtype AND e.ev=n.event
JOIN poloni_targets t ON t.kind=n.itemtype
WHERE n.entities_id=0 AND NOT EXISTS(SELECT 1 FROM glpi_notificationtargets a WHERE a.notifications_id=n.id AND a.type=1 AND a.items_id=t.actor);
SELECT n.itemtype,COUNT(DISTINCT n.id),count(*) FROM glpi_notifications n JOIN poloni_events e ON e.kind=n.itemtype AND e.ev=n.event JOIN poloni_targets t ON t.kind=n.itemtype JOIN glpi_notificationtargets a ON a.notifications_id=n.id AND a.type=1 AND a.items_id=t.actor AND a.is_exclusion=0 WHERE n.entities_id=0 AND n.is_active=1 GROUP BY 1;
COMMIT;
