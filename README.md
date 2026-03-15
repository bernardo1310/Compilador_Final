# Compilador em PHP

Projeto acadêmico desenvolvido na disciplina de **Compiladores**, com o objetivo de implementar as principais etapas de um compilador a partir do zero.

O sistema foi desenvolvido em **PHP** e possui uma interface web simples que permite inserir um código fonte e acompanhar o processo de análise realizado pelo compilador.

---

# Visão Geral

Este projeto demonstra o funcionamento básico de um compilador dividido em suas etapas clássicas:

1. Análise Léxica
2. Análise Sintática
3. Análise Semântica
4. Geração de Código

Cada etapa é implementada em módulos separados para facilitar a compreensão do fluxo de compilação.

---

# Arquitetura do Projeto

O compilador segue o fluxo tradicional:

Código Fonte
↓
Analisador Léxico
↓
Analisador Sintático
↓
Analisador Semântico
↓
Gerador de Código (Assembly)

---

# Estrutura do Projeto

```
Compilador_Final/

index.php                         # Interface web do compilador
analisadorLexico.php              # Análise léxica e geração de tokens
token.php                         # Estrutura de tokens
lexico.php                        # Regras do analisador léxico

analisadorSintaticoDescendente.php # Parser descendente
analisadorSintaticoSLR.php         # Parser SLR

analisadorSemantico.php           # Verificação semântica

GeradorCodigoAssembly.php         # Geração de código assembly
```

---

# Etapas do Compilador

## Análise Léxica

Responsável por ler o código fonte e transformá-lo em **tokens**, que são as unidades básicas reconhecidas pela linguagem.

Exemplos de tokens:

* Identificadores
* Palavras reservadas
* Operadores
* Literais
* Símbolos

---

## Análise Sintática

Responsável por verificar se a sequência de tokens segue a **gramática da linguagem**.

Neste projeto foram implementadas duas abordagens:

* **Parser Descendente**
* **Parser SLR**

---

## Análise Semântica

Após validar a estrutura do código, o analisador semântico verifica regras como:

* Declaração de variáveis
* Uso correto de identificadores
* Consistência de operações

---

## Geração de Código

Após todas as validações, o compilador gera **código Assembly**, representando a tradução do código fonte analisado.

---

# Interface Web

O projeto possui uma interface simples desenvolvida em **PHP**, onde é possível:

* Inserir um código fonte
* Executar o processo de compilação
* Visualizar tokens gerados
* Identificar erros léxicos ou sintáticos
* Ver o resultado da análise

---

# Tecnologias Utilizadas

* PHP
* HTML
* Conceitos de Compiladores
* Análise Léxica
* Parsing Sintático
* Análise Semântica
* Geração de Código

---

# Objetivo do Projeto

O principal objetivo deste projeto é **demonstrar na prática o funcionamento interno de um compilador**, explorando cada uma das etapas responsáveis por transformar código fonte em código executável.

---

# Autor

Projeto desenvolvido como atividade acadêmica na disciplina de **Compiladores**.
