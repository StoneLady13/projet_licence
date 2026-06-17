
/*==============================================================*/
/* Table : Finance                                              */
/*==============================================================*/
create table Finance
(
   idFinance            int not null,
   primary key (idFinance)
);

/*==============================================================*/
/* Table : Formation                                            */
/*==============================================================*/
create table Formation
(
   idFormation          int not null auto_increment,
   libelleFormation     int,
   codeFormation        int,
   primary key (idFormation)
);

/*==============================================================*/
/* Table : Produits                                             */
/*==============================================================*/
create table Produits
(
   idProduit            int not null auto_increment,
   libelleProd          varchar(254),
   dateExp              datetime,
   qteStok              int,
   prixDentre           int,
   prixDeVente          int,
   margeBenificiaire    int,
   primary key (idProduit)
);

/*==============================================================*/
/* Table : Revenu                                               */
/*==============================================================*/
create table Revenu
(
   idRevenu             int not null auto_increment,
   idFinance            int,
   idDepenses           int,
   idEtudiant           int not null,
   idDepannage          int,
   idVente              int,
   motifRevenu          varchar(254),
   montantRevenu        int,
   primary key (idRevenu)
);

/*==============================================================*/
/* Table : User                                                 */
/*==============================================================*/
create table User
(
   idUtilisateur        int not null auto_increment,
   nomUtlisateur        varchar(254),
   emailUtilisateur     varchar(254),
   telUtilisateur       int,
   lieuResidence        varchar(254),
   mdp                  varchar(254),
   dateConn             datetime,
   role                 varchar(254),
   primary key (idUtilisateur)
);

/*==============================================================*/
/* Table : Vente                                                */
/*==============================================================*/
create table Vente
(
   idVente              int not null auto_increment,
   idUtilisateur        int not null,
   idAgent              int not null,
   montantVente         int,
   dateVente            datetime,
   primary key (idVente)
);

alter table Appareils add constraint FK_association5 foreign key (idClient)
      references Client (idClient) on delete restrict on update restrict;

alter table Client add constraint FK_association10 foreign key (idVente)
      references Vente (idVente) on delete restrict on update restrict;

alter table Composants add constraint FK_association18 foreign key (App_idApp)
      references Appareils (idApp) on delete restrict on update restrict;

alter table Composants add constraint FK_association6 foreign key (idDepannage)
      references Depannage (idDepannage) on delete restrict on update restrict;

alter table Composants add constraint FK_association7 foreign key (idApp)
      references Appareils (idApp) on delete restrict on update restrict;

alter table Concerner add constraint FK_association19 foreign key (idVente)
      references Vente (idVente) on delete restrict on update restrict;

alter table Concerner add constraint FK_association2 foreign key (Pro_idProduit)
      references Produits (idProduit) on delete restrict on update restrict;

alter table Concerner add constraint FK_association2 foreign key (Ven_idVente)
      references Vente (idVente) on delete restrict on update restrict;

alter table Concerner add constraint FK_association20 foreign key (idProduit)
      references Produits (idProduit) on delete restrict on update restrict;

alter table Depannage add constraint FK_association12 foreign key (Rev_idRevenu)
      references Revenu (idRevenu) on delete restrict on update restrict;

alter table Depannage add constraint FK_association17 foreign key (idRevenu)
      references Revenu (idRevenu) on delete restrict on update restrict;

alter table Depenses add constraint FK_association3 foreign key (idFinance)
      references Finance (idFinance) on delete restrict on update restrict;

alter table Etudiant add constraint FK_association9 foreign key (idFormation)
      references Formation (idFormation) on delete restrict on update restrict;

alter table Revenu add constraint FK_association11 foreign key (idDepannage)
      references Depannage (idDepannage) on delete restrict on update restrict;

alter table Revenu add constraint FK_association13 foreign key (idEtudiant)
      references Etudiant (idEtudiant) on delete restrict on update restrict;

alter table Revenu add constraint FK_association14 foreign key (idVente)
      references Vente (idVente) on delete restrict on update restrict;

alter table Revenu add constraint FK_association15 foreign key (idDepenses)
      references Depenses (idDepenses) on delete restrict on update restrict;

alter table Revenu add constraint FK_association4 foreign key (idFinance)
      references Finance (idFinance) on delete restrict on update restrict;

alter table Vente add constraint FK_association1 foreign key (idAgent)
      references AgentVente (idAgent) on delete restrict on update restrict;

alter table Vente add constraint FK_association22 foreign key (idUtilisateur)
      references User (idUtilisateur) on delete restrict on update restrict;

